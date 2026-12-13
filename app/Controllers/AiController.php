<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Validation;
use App\Mcp\McpToolFailure;
use App\Models\AccountModel;
use App\Models\AiDraftModel;
use App\Models\BudgetModel;
use App\Models\DebtModel;
use App\Models\InvestmentModel;
use App\Models\SavingModel;
use App\Models\TransactionModel;
use finfo;
use App\Services\GeminiService;
use Throwable;

/**
 * Controller asisten AI Gemini multimodal (teks & voice note) dan konfirmasi draft.
 */
final class AiController extends BaseController
{
    public function parse(): void
    {
        $me = $this->requireAuth('user');
        $sourceType = (string)$this->request->post('source_type', 'text');
        $text = trim((string)$this->request->post('text', ''));
        $selectedContext = trim((string)$this->request->post('context', 'auto')) ?: 'auto';

        if (!in_array($sourceType, ['text', 'voice'], true)) {
            $this->fail('Jenis input AI tidak valid.');
        }
        if (Validation::textLength($text) > 4000) {
            $this->fail('Instruksi finansial maksimal 4.000 karakter.');
        }

        $audioPath = null;
        $audioMime = '';
        if ($sourceType === 'voice') {
            $audio = $this->request->file('audio');
            if (!$audio || ($audio['error'] ?? -1) !== UPLOAD_ERR_OK) {
                $code = $audio['error'] ?? -1;
                if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
                    $this->fail('Ukuran rekaman audio melebihi batas upload server.');
                }
                $this->fail('Rekaman suara tidak ditemukan.');
            }
            if ((int)$audio['size'] > 20 * 1024 * 1024) {
                $this->fail('Audio maksimal 20 MB.');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $rawMime = (string)$finfo->file($audio['tmp_name']);
            $ext = strtolower(pathinfo((string)($audio['name'] ?? ''), PATHINFO_EXTENSION));
            $mimeMap = [
                'audio/webm' => 'audio/webm',
                'video/webm' => 'audio/webm',
                'audio/ogg' => 'audio/ogg',
                'video/ogg' => 'audio/ogg',
                'application/ogg' => 'audio/ogg',
                'audio/wav' => 'audio/wav',
                'audio/x-wav' => 'audio/wav',
                'audio/wave' => 'audio/wav',
                'audio/mpeg' => 'audio/mp3',
                'audio/mp3' => 'audio/mp3',
                'audio/mp4' => 'audio/mp4',
                'video/mp4' => 'audio/mp4',
                'audio/m4a' => 'audio/mp4',
                'audio/x-m4a' => 'audio/mp4',
                'audio/aac' => 'audio/aac',
                'audio/flac' => 'audio/flac',
                'audio/x-flac' => 'audio/flac',
            ];
            $extMap = [
                'webm' => 'audio/webm',
                'ogg'  => 'audio/ogg',
                'wav'  => 'audio/wav',
                'mp3'  => 'audio/mp3',
                'm4a'  => 'audio/mp4',
                'mp4'  => 'audio/mp4',
                'aac'  => 'audio/aac',
                'flac' => 'audio/flac',
            ];
            $audioMime = $mimeMap[$rawMime] ?? ($extMap[$ext] ?? null);
            if (!$audioMime && str_starts_with($rawMime, 'audio/')) {
                $audioMime = $rawMime;
            }
            if (!$audioMime) {
                $audioMime = 'audio/webm';
            }
            $audioPath = $audio['tmp_name'];
        } elseif ($text === '') {
            $this->fail('Tulis instruksi finansial terlebih dahulu.');
        }

        $userId = (int)$me['id'];
        $names = (new AccountModel())->listActiveNamesByUser($userId);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        $service = new GeminiService($this->config);
        $payload = $service->extract($sourceType, $text, $audioPath, $audioMime, ['accounts' => $names], $selectedContext);

        $intent = $payload['intent'] ?? 'transaksi';
        $isAmbiguous = !empty($payload['is_ambiguous']);

        $id = (new AiDraftModel())->create($userId, $sourceType, $text, $payload, $intent, $selectedContext, $isAmbiguous);
        $this->audit($userId, 'ai.financial_parsed', 'ai_draft', $id, [
            'source_type' => $sourceType,
            'intent' => $intent,
            'is_ambiguous' => $isAmbiguous,
        ]);

        $message = 'Hasil AI siap diperiksa.';
        if ($isAmbiguous) {
            $message = $payload['ambiguity_reason'] ?? 'Terdapat keraguan konteks. Silakan konfirmasi domain yang sesuai.';
        } elseif (!empty($payload['missing_fields'])) {
            $message = 'Ada beberapa data yang perlu dilengkapi sebelum konfirmasi.';
        }

        $this->json([
            'ok' => true,
            'draft_id' => $id,
            'intent' => $intent,
            'is_ambiguous' => $isAmbiguous,
            'payload' => $payload,
            'message' => $message,
        ]);
    }

    public function confirm(): void
    {
        $me = $this->requireAuth('user');
        $userId = (int)$me['id'];
        $d = $this->body();
        $draftId = (int)($d['draft_id'] ?? 0);

        $drafts = new AiDraftModel();
        $draft = $drafts->lockPendingAndMarkProcessing($draftId, $userId);
        if (!$draft) {
            $this->fail('Draft AI tidak ditemukan atau sudah diproses.', 404);
        }

        $payload = json_decode((string)$draft['muatan'], true) ?: [];
        $intent = (string)($d['intent'] ?? $draft['niat'] ?? 'transaksi');
        $allowedIntents = ['transaksi', 'akun', 'anggaran', 'tabungan', 'hutang_piutang', 'investasi'];
        if (!in_array($intent, $allowedIntents, true)) {
            $drafts->revertToPending($draftId, $userId);
            $this->fail('Niat AI tidak dikenal. Draft dikembalikan ke status menunggu.', 422);
        }

        foreach ($d as $k => $v) {
            if ($k !== 'draft_id' && $v !== null && $v !== '') {
                $payload[$k] = $v;
            }
        }

        $accounts = new AccountModel();
        $entityId = null;
        $successMsg = 'Data berhasil disimpan dari asisten AI.';

        try {
            if ($intent === 'transaksi') {
                $accountId = (int)($d['account_id'] ?? $payload['account_id'] ?? 0);
                if ($accountId <= 0 && !empty($payload['account_name'])) {
                    $accountId = $accounts->findIdByName($userId, (string)$payload['account_name']);
                }
                if ($accountId <= 0) {
                    $accountId = $accounts->findFirstActiveId($userId);
                }

                $destinationId = !empty($d['destination_account_id'])
                    ? (int)$d['destination_account_id']
                    : (!empty($payload['destination_account_id']) ? (int)$payload['destination_account_id'] : null);
                if (($payload['type'] ?? '') === 'transfer' && !$destinationId && !empty($payload['destination_account_name'])) {
                    $foundDest = $accounts->findIdByName($userId, (string)$payload['destination_account_name']);
                    $destinationId = $foundDest > 0 ? $foundDest : null;
                }

                $entityId = (new TransactionModel($accounts))->create($userId, [
                    'type' => $payload['type'] ?? 'expense',
                    'amount' => $payload['amount'] ?? 0,
                    'category' => $payload['category'] ?? 'Lainnya',
                    'description' => $payload['description'] ?? '',
                    'occurred_at' => $payload['date'] ?? $payload['occurred_at'] ?? date('Y-m-d'),
                    'account_id' => $accountId,
                    'destination_account_id' => $destinationId,
                    'source' => $draft['sumber'] === 'voice' ? 'ai_voice' : 'ai_text',
                ]);
                $successMsg = 'Transaksi AI disimpan ke catatan keuangan.';
            } elseif ($intent === 'akun') {
                $entityId = $accounts->save($userId, [
                    'name' => $payload['name'] ?? $payload['akun_name'] ?? 'Akun Baru',
                    'account_type' => $payload['account_type'] ?? $payload['akun_type'] ?? 'cash',
                    'balance' => $payload['balance'] ?? $payload['akun_balance'] ?? 0,
                    'account_number' => $payload['account_number'] ?? $payload['akun_number'] ?? null,
                ]);
                $successMsg = 'Akun rekening baru berhasil dibuat oleh AI.';
            } elseif ($intent === 'anggaran') {
                $entityId = (new BudgetModel())->save($userId, [
                    'category' => $payload['category'] ?? $payload['anggaran_category'] ?? 'Lainnya',
                    'limit_amount' => $payload['limit_amount'] ?? $payload['anggaran_limit_amount'] ?? 0,
                    'month' => $payload['month'] ?? $payload['anggaran_month'] ?? date('Y-m-01'),
                ]);
                $successMsg = 'Target anggaran bulanan berhasil disimpan.';
            } elseif ($intent === 'tabungan') {
                $entityId = (new SavingModel($accounts))->create($userId, [
                    'name' => $payload['name'] ?? $payload['tabungan_name'] ?? 'Tabungan Baru',
                    'target_amount' => $payload['target_amount'] ?? $payload['tabungan_target_amount'] ?? 0,
                    'target_date' => $payload['target_date'] ?? $payload['tabungan_target_date'] ?? null,
                    'notes' => $payload['notes'] ?? $payload['tabungan_notes'] ?? null,
                ]);
                $successMsg = 'Target tabungan impian berhasil disimpan.';
            } elseif ($intent === 'hutang_piutang') {
                $entityId = (new DebtModel($accounts))->create($userId, [
                    'debt_type' => $payload['debt_type'] ?? $payload['hutang_type'] ?? 'payable',
                    'person_name' => $payload['person_name'] ?? $payload['hutang_person_name'] ?? 'Pihak Lain',
                    'total_amount' => $payload['total_amount'] ?? $payload['hutang_amount'] ?? 0,
                    'due_date' => $payload['due_date'] ?? $payload['hutang_due_date'] ?? null,
                    'description' => $payload['description'] ?? $payload['hutang_description'] ?? null,
                ]);
                $successMsg = 'Catatan hutang/piutang berhasil disimpan.';
            } elseif ($intent === 'investasi') {
                $accountId = (int)($d['account_id'] ?? $payload['account_id'] ?? 0);
                if ($accountId <= 0 && !empty($payload['account_name'])) {
                    $accountId = $accounts->findIdByName($userId, (string)$payload['account_name']);
                }
                $res = (new InvestmentModel())->recordTrade($userId, [
                    'asset_type' => $payload['asset_type'] ?? $payload['investasi_asset_type'] ?? 'crypto',
                    'symbol' => $payload['symbol'] ?? $payload['investasi_symbol'] ?? 'BTC',
                    'side' => $payload['side'] ?? $payload['investasi_action'] ?? 'buy',
                    'quantity' => $payload['quantity'] ?? $payload['investasi_quantity'] ?? 0,
                    'lots' => $payload['lots'] ?? $payload['investasi_lots'] ?? null,
                    'price' => $payload['price'] ?? $payload['investasi_price_idr'] ?? $payload['investasi_price_usd'] ?? 0,
                    'fee' => $payload['fee'] ?? $payload['investasi_fee'] ?? 0,
                    'amount_idr' => $payload['amount_idr'] ?? $payload['investasi_amount_idr'] ?? null,
                    'account_id' => $accountId,
                    'trade_date' => $payload['trade_date'] ?? $payload['investasi_date'] ?? date('Y-m-d'),
                    'note' => $payload['note'] ?? $payload['investasi_note'] ?? 'Input via AI',
                    'source' => $draft['sumber'] === 'voice' ? 'ai_voice' : 'ai_text',
                ], $this->config);
                $entityId = $res['trade_id'] ?? $res['asset_id'];
                $successMsg = 'Portofolio investasi berhasil diperbarui.';
            }

            $drafts->markConfirmed($draftId, $userId, $entityId);
            $this->audit($userId, 'ai.draft_confirmed', 'ai_draft', $draftId, ['intent' => $intent, 'entity_id' => $entityId]);
            $this->json(['ok' => true, 'message' => $successMsg, 'intent' => $intent, 'entity_id' => $entityId]);
        } catch (Throwable $inner) {
            $drafts->revertToPending($draftId, $userId);
            throw $inner;
        }
    }

    public function cancel(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new AiDraftModel())->cancel((int)($d['draft_id'] ?? 0), (int)$me['id']);
        $this->json(['ok' => true, 'message' => 'Draft AI dibatalkan.']);
    }
}
