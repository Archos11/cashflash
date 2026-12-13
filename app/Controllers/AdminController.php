<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Models\AdminModel;
use App\Models\MonitorModel;

/**
 * Controller modul Administrator (audit laporan, penangguhan akun, pencabutan relasi, & log aktivitas).
 */
final class AdminController extends BaseController
{
    public function data(): void
    {
        $this->requireAuth('admin');
        $data = (new AdminModel())->allData();
        $this->json(['ok' => true] + $data);
    }

    public function revokeLink(): void
    {
        $me = $this->requireAuth('admin');
        $d = $this->body();
        (new AdminModel())->revokeLink((int)$me['id'], (int)($d['link_id'] ?? 0));
        $this->json(['ok' => true, 'message' => 'Relasi pemantauan dicabut.']);
    }

    public function suspend(): void
    {
        $me = $this->requireAuth('admin');
        $d = $this->body();
        (new AdminModel())->suspendUserForReport((int)$me['id'], (int)($d['user_id'] ?? 0), (int)($d['report_id'] ?? 0));
        $this->json(['ok' => true, 'message' => 'Akun ditangguhkan selama 1 hari berdasarkan laporan yang belum dipenuhi.']);
    }

    public function auditReport(): void
    {
        $me = $this->requireAuth('admin');
        $d = $this->body();
        (new AdminModel())->auditReport(
            (int)$me['id'],
            (int)($d['report_id'] ?? 0),
            (string)($d['status'] ?? ''),
            trim((string)($d['admin_note'] ?? ''))
        );
        $this->json(['ok' => true, 'message' => 'Hasil audit laporan disimpan.']);
    }

    public function downloadEvidence(): void
    {
        $me = $this->requireAuth();
        $evidenceId = (int)$this->request->query('id', 0);
        $evidence = (new MonitorModel())->findEvidenceWithReport($evidenceId);

        if (!$evidence) {
            $this->fail('Bukti tidak ditemukan.', 404);
        }
        if ($me['role'] !== 'admin' && (int)$me['id'] !== (int)$evidence['owner_user_id'] && (int)$me['id'] !== (int)$evidence['reporter_user_id']) {
            $this->fail('Tidak punya akses ke bukti ini.', 403);
        }

        $this->audit((int)$me['id'], 'report.evidence_download', 'evidence', $evidenceId, [
            'report_id' => (int)($evidence['report_id'] ?? 0),
        ]);
        $path = dirname(__DIR__, 2) . '/storage/private/evidence/' . basename((string)$evidence['stored_name']);
        Response::downloadFile($path, (string)$evidence['original_name'], (string)$evidence['mime_type']);
    }
}
