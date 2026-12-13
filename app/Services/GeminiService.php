<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Service integrasi AI Gemini multimodal multi-konteks.
 * Fungsi: Mengekstraksi intensi finansial (transaksi/kas, akun, anggaran, tabungan, hutang/piutang, investasi)
 * dari teks bebas atau rekaman suara menjadi skema data terstruktur dan memvalidasi ambiguitas konteks.
 * Terhubung dengan: config/app.php (kredensial API), api/user.php (ekstraksi dan konfirmasi AI).
 */

final class GeminiService
{
    public function __construct(private array $config) {}

    /**
     * Ekstraksi teks atau audio voice note ke salah satu dari 6 domain keuangan dengan deteksi ambiguitas.
     */
    public function extract(string $sourceType, string $text, ?string $audioPath, string $audioMime, array $contextData, ?string $selectedContext = 'auto'): array
    {
        $key = $this->config['gemini']['key'] ?? '';
        $model = $this->config['gemini']['model'] ?? 'gemini-3.1-flash-lite';
        if ($key === '' || $key === 'YOUR_GEMINI_API_KEY') {
            throw new RuntimeException('GEMINI_API_KEY belum diisi pada file .env.');
        }

        $accountNames = $contextData['accounts'] ?? [];
        $selectedContext = strtolower(trim((string)$selectedContext)) ?: 'auto';
        if ($selectedContext === 'semua') {
            $selectedContext = 'auto';
        }

        // Susun prompt panduan ekstraksi data keuangan berbahasa Indonesia multi-domain
        $prompt = "Anda adalah parser keuangan pribadi berbahasa Indonesia cerdas di CashFlash.\n"
            . "Tugas Anda: mengekstrak data keuangan dari ucapan atau teks pengguna ke SALAH SATU dari 6 domain:\n"
            . "1. 'transaksi': pengeluaran rutin, pemasukan kas/gaji, belanja, atau transfer saldo antar akun.\n"
            . "2. 'akun': membuat rekening baru, dompet digital baru, atau kas baru (nama akun, jenis, saldo awal).\n"
            . "3. 'anggaran': menetapkan limit anggaran belanja bulanan untuk kategori tertentu.\n"
            . "4. 'tabungan': membuat target dana tabungan (nama impian, target nominal, target tanggal).\n"
            . "5. 'hutang_piutang': pinjaman uang kita ke orang (payable / hutang) atau uang orang ke kita (receivable / piutang).\n"
            . "6. 'investasi': transaksi aset kripto (BTC, ETH, SOL, BNB) atau saham Indonesia. Saham memakai ticker BEI seperti BBCA, jumlah lot, harga Rupiah, aksi beli (buy) atau jual (sell). Kripto memakai jumlah aset dan harga USD. Jangan memberi rekomendasi investasi.\n\n"
            . "Konteks yang dipilih pengguna di antarmuka: " . json_encode($selectedContext, JSON_UNESCAPED_UNICODE) . ".\n"
            . "Daftar akun milik pengguna: " . json_encode(array_values($accountNames), JSON_UNESCAPED_UNICODE) . ".\n"
            . "Tanggal hari ini: " . date('Y-m-d') . ".\n\n"
            . "ATURAN DETEKSI & AMBIGUITAS (is_ambiguous):\n"
            . "- Jika konteks pilihan BUKAN 'auto' dan berbeda jauh dari maksud ucapan pengguna (contoh: pilih 'tabungan' tapi bicara 'beli makan 25rb'), set is_ambiguous = true, isi candidate_intents dengan kedua domain tersebut, dan isi ambiguity_reason dengan penjelasan singkat.\n"
            . "- Jika konteks pilihan 'auto', namun masukan memiliki makna ganda (contoh: 'pinjam 500rb' bisa transaksi atau hutang; 'beli bitcoin 1jt' bisa pengeluaran kas atau trade kripto), set is_ambiguous = true, sertakan candidate_intents dan ambiguity_reason. Jangan menebak diam-diam jika ambigu!\n"
            . "- Jangan pernah mengarang nominal atau nama akun. Jika tidak disebutkan jelas, gunakan null dan masukkan nama field ke missing_fields.\n"
            . "- confidence adalah angka desimal 0.0 sampai 1.0.";

        $parts = [['text' => $prompt . "\n\nMasukan pengguna: " . ($text !== '' ? $text : 'Tolong dengarkan audio terlampir dan ekstrak data keuangannya.')]];

        if ($sourceType === 'voice') {
            if (!$audioPath || !is_file($audioPath)) throw new RuntimeException('File audio tidak ditemukan.');
            $size = filesize($audioPath);
            if ($size === false || $size > 20 * 1024 * 1024) throw new RuntimeException('Audio maksimal 20 MB.');
            $parts[] = [
                'inlineData' => [
                    'mimeType' => $audioMime,
                    'data' => base64_encode((string)file_get_contents($audioPath)),
                ],
            ];
        }

        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'intent' => [
                    'type' => 'STRING',
                    'enum' => ['transaksi', 'akun', 'anggaran', 'tabungan', 'hutang_piutang', 'investasi'],
                    'description' => 'Domain keuangan yang paling relevan',
                ],
                'confidence' => ['type' => 'NUMBER'],
                'is_ambiguous' => ['type' => 'BOOLEAN'],
                'candidate_intents' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'ambiguity_reason' => ['type' => 'STRING', 'nullable' => true],
                'missing_fields' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'questions' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],

                // Transaksi
                'transaksi_type' => ['type' => 'STRING', 'nullable' => true],
                'transaksi_amount' => ['type' => 'NUMBER', 'nullable' => true],
                'transaksi_category' => ['type' => 'STRING', 'nullable' => true],
                'transaksi_description' => ['type' => 'STRING', 'nullable' => true],
                'transaksi_date' => ['type' => 'STRING', 'nullable' => true],
                'transaksi_account_name' => ['type' => 'STRING', 'nullable' => true],
                'transaksi_destination_account_name' => ['type' => 'STRING', 'nullable' => true],

                // Akun
                'akun_name' => ['type' => 'STRING', 'nullable' => true],
                'akun_type' => ['type' => 'STRING', 'nullable' => true],
                'akun_balance' => ['type' => 'NUMBER', 'nullable' => true],
                'akun_number' => ['type' => 'STRING', 'nullable' => true],

                // Anggaran
                'anggaran_category' => ['type' => 'STRING', 'nullable' => true],
                'anggaran_limit_amount' => ['type' => 'NUMBER', 'nullable' => true],
                'anggaran_month' => ['type' => 'STRING', 'nullable' => true],

                // Tabungan
                'tabungan_name' => ['type' => 'STRING', 'nullable' => true],
                'tabungan_target_amount' => ['type' => 'NUMBER', 'nullable' => true],
                'tabungan_target_date' => ['type' => 'STRING', 'nullable' => true],
                'tabungan_notes' => ['type' => 'STRING', 'nullable' => true],

                // Hutang Piutang
                'hutang_type' => ['type' => 'STRING', 'nullable' => true],
                'hutang_person_name' => ['type' => 'STRING', 'nullable' => true],
                'hutang_amount' => ['type' => 'NUMBER', 'nullable' => true],
                'hutang_due_date' => ['type' => 'STRING', 'nullable' => true],
                'hutang_description' => ['type' => 'STRING', 'nullable' => true],

                // Investasi
                'investasi_asset_type' => ['type' => 'STRING', 'enum' => ['crypto', 'stock'], 'nullable' => true],
                'investasi_symbol' => ['type' => 'STRING', 'nullable' => true],
                'investasi_action' => ['type' => 'STRING', 'nullable' => true],
                'investasi_quantity' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_lots' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_price_usd' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_price_idr' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_fee' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_amount_idr' => ['type' => 'NUMBER', 'nullable' => true],
                'investasi_account_name' => ['type' => 'STRING', 'nullable' => true],
                'investasi_date' => ['type' => 'STRING', 'nullable' => true],
                'investasi_note' => ['type' => 'STRING', 'nullable' => true],
            ],
            'required' => ['intent', 'confidence', 'is_ambiguous', 'candidate_intents', 'missing_fields', 'questions'],
        ];

        $body = [
            'contents' => [['role' => 'user', 'parts' => $parts]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema, 'temperature' => 0.1],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_ONLY_HIGH'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_ONLY_HIGH'],
            ],
        ];

        $payloadJson = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        // ponytail: fallback chain handles transient Google model throttles; expand if custom gateway introduced.
        $candidates = array_values(array_unique(array_filter([$model, 'gemini-3.1-flash-lite', 'gemini-3-flash-preview', 'gemini-3.1-flash-lite-preview'])));
        $lastException = null;
        $decoded = null;

        foreach ($candidates as $candidateModel) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($candidateModel) . ':generateContent?key=' . rawurlencode($key);
            $response = false;
            $status = 0;

            if (extension_loaded('curl')) {
                $ch = curl_init($url);
                curl_setopt_array($ch, [
                    CURLOPT_POST => true,
                    CURLOPT_POSTFIELDS => $payloadJson,
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                    CURLOPT_TIMEOUT => 12,
                    CURLOPT_CONNECTTIMEOUT => 5,
                    CURLOPT_SSL_VERIFYPEER => false,
                ]);
                $response = curl_exec($ch);
                $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
            } else {
                $context = stream_context_create([
                    'http' => [
                        'method' => 'POST',
                        'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                        'content' => $payloadJson,
                        'timeout' => 12,
                        'ignore_errors' => true,
                    ],
                    'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
                ]);
                $response = @file_get_contents($url, false, $context);
                $statusLine = $http_response_header[0] ?? '';
                preg_match('/\s(\d{3})\s/', $statusLine, $match);
                $status = (int)($match[1] ?? 0);
            }

            if ($response === false || $status < 200 || $status >= 300) {
                $detail = 'Gemini API tidak dapat memproses permintaan.';
                if ($response !== false) {
                    $resDecoded = json_decode((string)$response, true);
                    $detail = $resDecoded['error']['message'] ?? $detail;
                }
                $lastException = new RuntimeException('Gemini API (' . ($status ?: 'network') . '): ' . $detail);
                if ((!$response || in_array($status, [0, 404, 429, 500, 502, 503, 504], true)) && count($candidates) > 1) {
                    continue;
                }
                throw $lastException;
            }

            $decoded = json_decode((string)$response, true);
            if (isset($decoded['candidates'][0]['content']['parts'][0]['text'])) {
                break;
            }
        }

        if (!$decoded && $lastException) {
            throw $lastException;
        }

        $output = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($output) || $output === '') throw new RuntimeException('Gemini tidak mengembalikan respon.');
        $payload = json_decode($output, true);
        if (!is_array($payload)) throw new RuntimeException('Hasil Gemini bukan JSON yang valid.');

        $intent = (string)($payload['intent'] ?? 'transaksi');
        if (!in_array($intent, ['transaksi', 'akun', 'anggaran', 'tabungan', 'hutang_piutang', 'investasi'], true)) {
            $intent = 'transaksi';
            $payload['intent'] = 'transaksi';
        }

        // Cek konflik konteks pilihan vs niat terdeteksi
        $isAmbiguous = !empty($payload['is_ambiguous']);
        $candidatesList = array_values(array_unique(array_map('strval', $payload['candidate_intents'] ?? [])));
        $ambiguityReason = $payload['ambiguity_reason'] ?? null;

        if ($selectedContext !== 'auto' && $selectedContext !== $intent) {
            $isAmbiguous = true;
            if (!$ambiguityReason) {
                $ambiguityReason = 'Anda memilih konteks "' . $selectedContext . '", namun instruksi tampak seperti "' . $intent . '". Konfirmasi konteks yang benar.';
            }
            if (!in_array($selectedContext, $candidatesList, true)) {
                $candidatesList[] = $selectedContext;
            }
            if (!in_array($intent, $candidatesList, true)) {
                $candidatesList[] = $intent;
            }
        }

        $payload['is_ambiguous'] = $isAmbiguous;
        $payload['candidate_intents'] = array_values(array_unique($candidatesList));
        $payload['ambiguity_reason'] = $ambiguityReason;

        $missingFields = array_values(array_unique(array_map('strval', $payload['missing_fields'] ?? [])));
        $payload['questions'] = array_values(array_filter(array_map('strval', $payload['questions'] ?? [])));
        $payload['confidence'] = max(0, min(1, (float)($payload['confidence'] ?? 0)));

        // Normalisasi data sesuai intent dan petakan ke atribut standar
        if ($intent === 'transaksi') {
            $rawType = strtolower(trim((string)($payload['transaksi_type'] ?? '')));
            if (in_array($rawType, ['pengeluaran', 'keluar', 'expense', 'beli', 'bayar'], true)) {
                $payload['type'] = 'expense';
            } elseif (in_array($rawType, ['pemasukan', 'masuk', 'income', 'gaji', 'terima'], true)) {
                $payload['type'] = 'income';
            } elseif (in_array($rawType, ['transfer', 'pindah', 'kirim'], true)) {
                $payload['type'] = 'transfer';
            } else {
                $payload['type'] = in_array($rawType, ['income', 'expense', 'transfer'], true) ? $rawType : null;
            }

            $payload['amount'] = is_numeric($payload['transaksi_amount'] ?? null) ? (float)$payload['transaksi_amount'] : null;
            $payload['category'] = (string)($payload['transaksi_category'] ?? 'Lainnya');
            if (function_exists('normalize_category') && $payload['category'] !== '') {
                $payload['category'] = normalize_category($payload['category'], (string)($payload['type'] ?? 'expense'));
            }
            $payload['description'] = trim((string)($payload['transaksi_description'] ?? ''));
            $payload['date'] = (string)($payload['transaksi_date'] ?? date('Y-m-d'));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payload['date'])) {
                $payload['date'] = date('Y-m-d');
            }
            $payload['account_name'] = trim((string)($payload['transaksi_account_name'] ?? '')) ?: null;
            $payload['destination_account_name'] = trim((string)($payload['transaksi_destination_account_name'] ?? '')) ?: null;

            if (!$payload['type']) $missingFields[] = 'type';
            if (!$payload['amount'] || $payload['amount'] <= 0) $missingFields[] = 'amount';
            if (!$payload['category']) $missingFields[] = 'category';
            if (!$payload['date']) $missingFields[] = 'date';
            if (empty($payload['account_name'])) $missingFields[] = 'account_name';
            if ($payload['type'] === 'transfer' && empty($payload['destination_account_name'])) {
                $missingFields[] = 'destination_account_name';
            }
        } elseif ($intent === 'akun') {
            $rawAkunType = strtolower(trim((string)($payload['akun_type'] ?? '')));
            if (in_array($rawAkunType, ['tunai', 'cash', 'dompet'], true)) {
                $payload['account_type'] = 'cash';
            } elseif (in_array($rawAkunType, ['bank', 'rekening'], true)) {
                $payload['account_type'] = 'bank';
            } elseif (in_array($rawAkunType, ['ewallet', 'e-wallet', 'gopay', 'ovo', 'dana', 'shopeepay'], true)) {
                $payload['account_type'] = 'ewallet';
            } else {
                $payload['account_type'] = in_array($rawAkunType, ['cash', 'bank', 'ewallet', 'other'], true) ? $rawAkunType : 'cash';
            }
            $payload['name'] = trim((string)($payload['akun_name'] ?? ''));
            $payload['balance'] = is_numeric($payload['akun_balance'] ?? null) ? (float)$payload['akun_balance'] : 0.0;
            $payload['account_number'] = trim((string)($payload['akun_number'] ?? '')) ?: null;

            if ($payload['name'] === '') $missingFields[] = 'name';
        } elseif ($intent === 'anggaran') {
            $payload['category'] = trim((string)($payload['anggaran_category'] ?? ''));
            if (function_exists('normalize_category') && $payload['category'] !== '') {
                $payload['category'] = normalize_category($payload['category'], 'expense');
            }
            $payload['limit_amount'] = is_numeric($payload['anggaran_limit_amount'] ?? null) ? (float)$payload['anggaran_limit_amount'] : null;
            $month = (string)($payload['anggaran_month'] ?? date('Y-m-01'));
            $payload['month'] = date('Y-m-01', strtotime($month) ?: time());

            if ($payload['category'] === '') $missingFields[] = 'category';
            if (!$payload['limit_amount'] || $payload['limit_amount'] <= 0) $missingFields[] = 'limit_amount';
        } elseif ($intent === 'tabungan') {
            $payload['name'] = trim((string)($payload['tabungan_name'] ?? ''));
            $payload['target_amount'] = is_numeric($payload['tabungan_target_amount'] ?? null) ? (float)$payload['tabungan_target_amount'] : null;
            $payload['target_date'] = trim((string)($payload['tabungan_target_date'] ?? '')) ?: null;
            $payload['notes'] = trim((string)($payload['tabungan_notes'] ?? '')) ?: null;

            if ($payload['name'] === '') $missingFields[] = 'name';
            if (!$payload['target_amount'] || $payload['target_amount'] <= 0) $missingFields[] = 'target_amount';
        } elseif ($intent === 'hutang_piutang') {
            $rawHutang = strtolower(trim((string)($payload['hutang_type'] ?? '')));
            if (in_array($rawHutang, ['hutang', 'utang', 'payable', 'pinjam', 'berhutang'], true)) {
                $payload['debt_type'] = 'payable';
            } elseif (in_array($rawHutang, ['piutang', 'receivable', 'meminjamkan', 'pinjamkan'], true)) {
                $payload['debt_type'] = 'receivable';
            } else {
                $payload['debt_type'] = in_array($rawHutang, ['payable', 'receivable'], true) ? $rawHutang : 'payable';
            }
            $payload['person_name'] = trim((string)($payload['hutang_person_name'] ?? ''));
            $payload['total_amount'] = is_numeric($payload['hutang_amount'] ?? null) ? (float)$payload['hutang_amount'] : null;
            $payload['due_date'] = trim((string)($payload['hutang_due_date'] ?? '')) ?: null;
            $payload['description'] = trim((string)($payload['hutang_description'] ?? '')) ?: null;

            if ($payload['person_name'] === '') $missingFields[] = 'person_name';
            if (!$payload['total_amount'] || $payload['total_amount'] <= 0) $missingFields[] = 'total_amount';
        } elseif ($intent === 'investasi') {
            $sym = strtoupper(trim((string)($payload['investasi_symbol'] ?? '')));
            $assetType = strtolower(trim((string)($payload['investasi_asset_type'] ?? '')));
            if ($assetType === 'saham') $assetType = 'stock';
            if ($assetType === 'kripto') $assetType = 'crypto';
            if ($assetType === '' || !in_array($assetType, ['crypto', 'stock'], true)) {
                $assetType = in_array($sym, ['BTC', 'ETH', 'SOL', 'BNB'], true) ? 'crypto' : 'stock';
            }
            if ($assetType === 'crypto' && !in_array($sym, ['BTC', 'ETH', 'SOL', 'BNB'], true)) $sym = 'BTC';
            if ($assetType === 'stock') $sym = preg_replace('/\.JK$/', '', $sym) ?? '';
            $payload['symbol'] = $sym;
            $payload['asset_type'] = $assetType;
            $rawAction = strtolower(trim((string)($payload['investasi_action'] ?? '')));
            if (in_array($rawAction, ['beli', 'buy'], true)) {
                $payload['side'] = 'buy';
            } elseif (in_array($rawAction, ['jual', 'sell'], true)) {
                $payload['side'] = 'sell';
            } else {
                $payload['side'] = in_array($rawAction, ['buy', 'sell'], true) ? $rawAction : 'buy';
            }
            $payload['quantity'] = is_numeric($payload['investasi_quantity'] ?? null) ? (float)$payload['investasi_quantity'] : null;
            $payload['lots'] = is_numeric($payload['investasi_lots'] ?? null) ? (int)$payload['investasi_lots'] : null;
            $payload['price'] = $assetType === 'stock'
                ? (is_numeric($payload['investasi_price_idr'] ?? null) ? (float)$payload['investasi_price_idr'] : null)
                : (is_numeric($payload['investasi_price_usd'] ?? null) ? (float)$payload['investasi_price_usd'] : null);
            $payload['fee'] = is_numeric($payload['investasi_fee'] ?? null) ? (float)$payload['investasi_fee'] : 0.0;
            $payload['amount_idr'] = is_numeric($payload['investasi_amount_idr'] ?? null) ? (float)$payload['investasi_amount_idr'] : null;
            $payload['account_name'] = trim((string)($payload['investasi_account_name'] ?? '')) ?: null;
            $payload['trade_date'] = (string)($payload['investasi_date'] ?? date('Y-m-d'));
            $payload['note'] = trim((string)($payload['investasi_note'] ?? '')) ?: null;

            if ($assetType === 'stock') {
                if ($sym === '' || !preg_match('/^[A-Z0-9]{1,10}$/', $sym)) $missingFields[] = 'symbol';
                if (!$payload['lots'] || $payload['lots'] <= 0) $missingFields[] = 'lots';
            } elseif (!$payload['quantity'] || $payload['quantity'] <= 0) {
                $missingFields[] = 'quantity';
            }
            if (!$payload['price'] || $payload['price'] <= 0) $missingFields[] = 'price';
            if (empty($payload['account_name'])) $missingFields[] = 'account_name';
        }

        $payload['missing_fields'] = array_values(array_unique($missingFields));
        return $payload;
    }
}
