<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\DashboardModel;
use App\Models\MonitorModel;
use finfo;
use Throwable;

/**
 * Controller modul Pemantau (Monitor) dan manajemen bukti laporan.
 */
final class MonitorController extends BaseController
{
    public function disconnect(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        (new MonitorModel())->disconnectByOwner((int)$me['id'], (int)($d['link_id'] ?? 0));
        $this->json(['ok' => true, 'message' => 'Akses pemantau sudah dicabut.']);
    }

    public function code(): void
    {
        $me = $this->requireAuth('monitor');
        $this->json(['ok' => true, 'invite' => (new MonitorModel())->ensureInvite((int)$me['id'])]);
    }

    public function regenerateCode(): void
    {
        $me = $this->requireAuth('monitor');
        $invite = (new MonitorModel())->regenerateInvite((int)$me['id']);
        $this->json(['ok' => true, 'invite' => $invite]);
    }

    public function myReports(): void
    {
        $me = $this->requireAuth('monitor');
        $reports = (new MonitorModel())->listReportsByReporter((int)$me['id']);
        $this->json(['ok' => true, 'reports' => $reports]);
    }

    public function connect(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $code = strtoupper(trim((string)($d['code'] ?? '')));
        (new MonitorModel())->connectByCode((int)$me['id'], $code);
        $this->json(['ok' => true, 'message' => 'Pemantau berhasil dihubungkan.']);
    }

    public function overview(): void
    {
        $me = $this->requireAuth('monitor');
        $linkId = (int)$this->request->query('link_id', 0);
        $monitorModel = new MonitorModel();

        if (!$linkId) {
            $links = $monitorModel->listActiveLinksForMonitor((int)$me['id']);
            $this->json(['ok' => true, 'links' => $links]);
        }

        $owner = $monitorModel->linkedOwner((int)$me['id'], $linkId);
        $this->audit((int)$me['id'], 'monitor.overview', 'monitor_link', $linkId, ['owner_id' => (int)$owner['owner_id']]);
        $data = (new DashboardModel())->getUserDataset((int)$owner['owner_id']);
        unset($data['ai_drafts'], $data['reports']);
        $data['reports'] = [];
        $this->json(['ok' => true, 'owner' => $owner, 'data' => $data]);
    }

    public function createReport(): void
    {
        $me = $this->requireAuth('monitor');
        $d = $this->body();
        $linkId = (int)($d['monitor_link_id'] ?? 0);
        $monitorModel = new MonitorModel();
        $owner = $monitorModel->linkedOwner((int)$me['id'], $linkId);

        $title = trim((string)($d['title'] ?? ''));
        $description = trim((string)($d['description'] ?? ''));
        $txId = !empty($d['transaction_id']) ? (int)$d['transaction_id'] : null;

        if ($title === '' || $description === '') {
            $this->fail('Judul dan penjelasan laporan wajib diisi.');
        }

        $id = $monitorModel->createReport((int)$me['id'], (int)$owner['owner_id'], $linkId, $txId, $title, $description);
        $this->json(['ok' => true, 'message' => 'Laporan dikirim. Pemilik perlu mengunggah bukti transaksi.', 'id' => $id], 201);
    }

    public function uploadEvidence(): void
    {
        $me = $this->requireAuth('user');
        $reportId = (int)$this->request->post('report_id', 0);
        $note = trim((string)$this->request->post('note', ''));

        $monitorModel = new MonitorModel();
        $report = $monitorModel->getReportForUser($reportId, (int)$me['id']);

        if (in_array($report['status'], ['resolved', 'rejected'], true)) {
            $this->fail('Laporan sudah ditutup dan tidak menerima bukti tambahan.', 409);
        }

        $file = $this->request->file('evidence');
        if (!$file || ($file['error'] ?? -1) !== UPLOAD_ERR_OK) {
            $this->fail('File bukti belum dipilih atau gagal diunggah.');
        }
        if ((int)$file['size'] <= 0 || (int)$file['size'] > (int)$this->config['upload_max_bytes']) {
            $this->fail('Ukuran bukti maksimal 5 MB.');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
        if (!isset($allowed[$mime])) {
            $this->fail('Format bukti hanya JPG, PNG, WEBP, atau PDF.');
        }

        $stored = bin2hex(random_bytes(20)) . '.' . $allowed[$mime];
        $targetDir = dirname(__DIR__, 2) . '/storage/private/evidence';
        if (!is_dir($targetDir) && !mkdir($targetDir, 0700, true) && !is_dir($targetDir)) {
            Response::fail('Folder bukti tidak dapat dibuat.', 500);
        }
        if (!move_uploaded_file($file['tmp_name'], $targetDir . '/' . $stored)) {
            Response::fail('File bukti gagal disimpan.', 500);
        }

        try {
            $monitorModel->addEvidence(
                $reportId,
                (int)$me['id'],
                substr(basename((string)$file['name']), 0, 255),
                $stored,
                $mime,
                (int)$file['size'],
                $note ?: null
            );
        } catch (Throwable $e) {
            @unlink($targetDir . '/' . $stored);
            throw $e;
        }

        $this->json(['ok' => true, 'message' => 'Bukti berhasil dikirim. Laporan menunggu pemeriksaan.']);
    }

    public function ownerReports(): void
    {
        $me = $this->requireAuth('user');
        $reports = (new MonitorModel())->listReportsForOwnerWithEvidenceCount((int)$me['id']);
        $this->json(['ok' => true, 'reports' => $reports]);
    }
}
