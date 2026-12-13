<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;

/**
 * Model data administrasi, audit laporan, penangguhan akun, dan log aktivitas.
 */
final class AdminModel extends BaseModel
{
    public function dashboardCounts(): array
    {
        $counts = [];
        $tableMap = [
            'users' => 'pengguna',
            'transactions' => 'transaksi',
            'monitor_links' => 'hubungan_pemantau',
            'reports' => 'laporan',
            'activity_logs' => 'log_aktivitas',
        ];
        foreach ($tableMap as $key => $table) {
            $counts[$key] = (int)$this->db()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
        }
        return $counts;
    }

    public function allData(): array
    {
        $pdo = $this->db();
        $users = $pdo->query(
            "SELECT id_pengguna AS id, nama AS name, email, peran AS role, status,
                    terkunci_sampai AS locked_until, login_terakhir_pada AS last_login_at, dibuat_pada AS created_at
             FROM pengguna WHERE peran <> 'admin' ORDER BY dibuat_pada DESC LIMIT 200"
        )->fetchAll();

        $reports = $pdo->query(
            "SELECT r.id_laporan AS id, r.id_pemilik AS owner_user_id, r.judul AS title, r.keterangan AS description,
                    r.status, r.catatan_admin AS admin_note, r.dibuat_pada AS created_at,
                    owner.nama AS owner_name, reporter.nama AS reporter_name, r.id_transaksi AS transaction_id,
                    (SELECT COUNT(*) FROM bukti_laporan re WHERE re.id_laporan = r.id_laporan) AS evidence_count,
                    COALESCE((SELECT json_agg(json_build_object('id', re.id_bukti_laporan, 'original_name', re.nama_asli, 'mime_type', re.jenis_mime))
                              FROM bukti_laporan re WHERE re.id_laporan = r.id_laporan), '[]'::json) AS evidences
             FROM laporan r
             JOIN pengguna owner ON owner.id_pengguna = r.id_pemilik
             JOIN pengguna reporter ON reporter.id_pengguna = r.id_pelapor
             ORDER BY r.dibuat_pada DESC LIMIT 100"
        )->fetchAll();

        $links = $pdo->query(
            'SELECT ml.id_hubungan_pemantau AS id, ml.kode_undangan AS link_code, ml.status,
                    ml.dibuat_pada AS created_at, ml.terhubung_pada AS linked_at,
                    monitor.nama AS monitor_name, owner.nama AS owner_name
             FROM hubungan_pemantau ml
             JOIN pengguna monitor ON monitor.id_pengguna = ml.id_pemantau
             LEFT JOIN pengguna owner ON owner.id_pengguna = ml.id_pemilik
             ORDER BY ml.dibuat_pada DESC LIMIT 100'
        )->fetchAll();

        $logs = $pdo->query(
            'SELECT l.id_log_aktivitas AS id, l.aksi AS action, l.jenis_entitas AS entity_type,
                    l.id_entitas AS entity_id, l.metadata, l.alamat_ip AS ip_address,
                    l.dibuat_pada AS created_at, u.nama AS actor_name, u.email AS actor_email
             FROM log_aktivitas l
             LEFT JOIN pengguna u ON u.id_pengguna = l.id_pelaku
             ORDER BY l.dibuat_pada DESC LIMIT 100'
        )->fetchAll();

        return ['users' => $users, 'reports' => $reports, 'links' => $links, 'logs' => $logs];
    }

    public function revokeLink(int $adminId, int $linkId): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE hubungan_pemantau SET status = 'revoked' WHERE id_hubungan_pemantau = :id AND status <> 'revoked' RETURNING id_hubungan_pemantau"
        );
        $stmt->execute(['id' => $linkId]);
        if (!$stmt->fetchColumn()) {
            Response::fail('Relasi tidak ditemukan atau sudah dicabut.', 404);
        }
        Auth::auditLog($adminId, 'admin.monitor_link_revoked', 'monitor_link', $linkId);
    }

    public function suspendUserForReport(int $adminId, int $userId, int $reportId): void
    {
        if ($userId <= 0 || $userId === $adminId || $reportId <= 0) {
            Response::fail('Penangguhan harus terhubung dengan laporan yang belum dipenuhi.');
        }

        $pdo = $this->db();
        $check = $pdo->prepare(
            "SELECT r.id_laporan AS id FROM laporan r
             WHERE r.id_laporan = :report AND r.id_pemilik = :user AND r.status = 'awaiting_evidence'
               AND NOT EXISTS (SELECT 1 FROM bukti_laporan re WHERE re.id_laporan = r.id_laporan)"
        );
        $check->execute(['report' => $reportId, 'user' => $userId]);
        if (!$check->fetchColumn()) {
            Response::fail('Penangguhan hanya dapat dilakukan untuk laporan aktif yang belum memiliki bukti.', 409);
        }

        $stmt = $pdo->prepare(
            "UPDATE pengguna SET status = 'suspended', terkunci_sampai = NOW() + INTERVAL '1 day', diperbarui_pada = NOW()
             WHERE id_pengguna = :id AND peran <> 'admin' RETURNING id_pengguna"
        );
        $stmt->execute(['id' => $userId]);
        if (!$stmt->fetchColumn()) {
            Response::fail('Pengguna tidak ditemukan atau tidak dapat ditangguhkan.', 404);
        }
        Auth::auditLog($adminId, 'admin.user_suspended_1d', 'user', $userId, ['report_id' => $reportId]);
    }

    public function auditReport(int $adminId, int $reportId, string $status, string $note): void
    {
        if (!in_array($status, ['resolved', 'rejected', 'under_review'], true)) {
            Response::fail('Status audit tidak valid.');
        }
        $stmt = $this->db()->prepare(
            'UPDATE laporan SET status = :status, catatan_admin = :note, id_auditor = :admin, diaudit_pada = NOW(), diperbarui_pada = NOW()
             WHERE id_laporan = :id RETURNING id_laporan'
        );
        $stmt->execute(['status' => $status, 'note' => $note ?: null, 'admin' => $adminId, 'id' => $reportId]);
        if (!$stmt->fetchColumn()) {
            Response::fail('Laporan tidak ditemukan.', 404);
        }
        Auth::auditLog($adminId, 'admin.report_audited', 'report', $reportId, ['status' => $status]);
    }
}
