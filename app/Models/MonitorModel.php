<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use PDOException;
use RuntimeException;

/**
 * Model relasi pemantau, laporan kejanggalan, dan bukti laporan (`hubungan_pemantau`, `laporan`, `bukti_laporan`).
 */
final class MonitorModel extends BaseModel
{
    public function ensureInvite(int $monitorId): array
    {
        $pdo = $this->db();
        $stmt = $pdo->prepare(
            "SELECT id_hubungan_pemantau AS id, kode_undangan AS link_code
             FROM hubungan_pemantau
             WHERE id_pemantau = :monitor AND id_pemilik IS NULL AND status = 'pending'
             ORDER BY dibuat_pada DESC LIMIT 1"
        );
        $stmt->execute(['monitor' => $monitorId]);
        $existing = $stmt->fetch();
        if ($existing) {
            return $existing;
        }

        for ($i = 0; $i < 5; $i++) {
            $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
            try {
                $insert = $pdo->prepare(
                    "INSERT INTO hubungan_pemantau (id_pemantau, kode_undangan, status)
                     VALUES (:monitor, :code, 'pending')
                     RETURNING id_hubungan_pemantau AS id, kode_undangan AS link_code"
                );
                $insert->execute(['monitor' => $monitorId, 'code' => $code]);
                return $insert->fetch();
            } catch (PDOException $ex) {
                if ($ex->getCode() !== '23505') {
                    throw $ex;
                }
            }
        }
        throw new RuntimeException('Tidak berhasil membuat kode pemantau unik setelah 5 percobaan.');
    }

    public function listLinksForMonitor(int $monitorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT ml.id_hubungan_pemantau AS id, ml.kode_undangan AS link_code, ml.status,
                    ml.terhubung_pada AS linked_at, u.nama AS owner_name, u.email AS owner_email
             FROM hubungan_pemantau ml
             LEFT JOIN pengguna u ON u.id_pengguna = ml.id_pemilik
             WHERE ml.id_pemantau = :monitor ORDER BY ml.dibuat_pada DESC'
        );
        $stmt->execute(['monitor' => $monitorId]);
        return $stmt->fetchAll();
    }

    public function listActiveLinksForMonitor(int $monitorId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT ml.id_hubungan_pemantau AS id, ml.terhubung_pada AS linked_at,
                    u.id_pengguna AS owner_id, u.nama AS owner_name, u.email AS owner_email
             FROM hubungan_pemantau ml
             JOIN pengguna u ON u.id_pengguna = ml.id_pemilik
             WHERE ml.id_pemantau = :monitor AND ml.status = 'active' ORDER BY u.nama"
        );
        $stmt->execute(['monitor' => $monitorId]);
        return $stmt->fetchAll();
    }

    public function listActiveMonitorsForOwner(int $ownerId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT ml.id_hubungan_pemantau AS id, ml.terhubung_pada AS linked_at,
                    monitor.nama AS monitor_name, monitor.email AS monitor_email
             FROM hubungan_pemantau ml
             JOIN pengguna monitor ON monitor.id_pengguna = ml.id_pemantau
             WHERE ml.id_pemilik = :user AND ml.status = 'active' ORDER BY ml.terhubung_pada DESC"
        );
        $stmt->execute(['user' => $ownerId]);
        return $stmt->fetchAll();
    }

    public function linkedOwner(int $monitorId, int $linkId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT ml.id_hubungan_pemantau AS link_id, u.id_pengguna AS owner_id,
                    u.nama AS owner_name, u.email AS owner_email
             FROM hubungan_pemantau ml
             JOIN pengguna u ON u.id_pengguna = ml.id_pemilik
             WHERE ml.id_hubungan_pemantau = :link AND ml.id_pemantau = :monitor AND ml.status = 'active'"
        );
        $stmt->execute(['link' => $linkId, 'monitor' => $monitorId]);
        $owner = $stmt->fetch();
        if (!$owner) {
            Response::fail('Relasi pemantauan tidak ditemukan atau sudah tidak aktif.', 404);
        }
        return $owner;
    }

    public function regenerateInvite(int $monitorId): array
    {
        $this->db()->prepare(
            "UPDATE hubungan_pemantau SET status = 'revoked' WHERE id_pemantau = :monitor AND id_pemilik IS NULL AND status = 'pending'"
        )->execute(['monitor' => $monitorId]);
        $invite = $this->ensureInvite($monitorId);
        Auth::auditLog($monitorId, 'monitor.invite_regenerated', 'monitor_link', (int)$invite['id']);
        return $invite;
    }

    public function disconnectByOwner(int $ownerId, int $linkId): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE hubungan_pemantau SET status = 'revoked'
             WHERE id_hubungan_pemantau = :id AND id_pemilik = :owner AND status = 'active'
             RETURNING id_hubungan_pemantau AS id, id_pemantau"
        );
        $stmt->execute(['id' => $linkId, 'owner' => $ownerId]);
        $link = $stmt->fetch();
        if (!$link) {
            Response::fail('Relasi aktif tidak ditemukan.', 404);
        }
        Auth::auditLog($ownerId, 'monitor.disconnected_by_owner', 'monitor_link', $linkId);
        Auth::auditLog((int)$link['id_pemantau'], 'monitor.disconnected', 'monitor_link', $linkId);
    }

    public function connectByCode(int $ownerId, string $code): void
    {
        if (!preg_match('/^[A-F0-9]{10}$/', $code)) {
            Response::fail('Kode pemantauan harus 10 karakter.');
        }

        $pdo = $this->db();
        $checkSelf = $pdo->prepare('SELECT id_pemantau FROM hubungan_pemantau WHERE kode_undangan = :code');
        $checkSelf->execute(['code' => $code]);
        $pemantauId = (int)$checkSelf->fetchColumn();
        if ($pemantauId <= 0) {
            Response::fail('Kode undangan tidak ditemukan.', 404);
        }
        if ($pemantauId === $ownerId) {
            Response::fail('Anda tidak dapat menghubungkan akun dengan kode pemantau milik sendiri.');
        }

        $checkActive = $pdo->prepare(
            "SELECT id_pemilik FROM hubungan_pemantau WHERE id_pemantau = :pemantau AND status = 'active' AND id_pemilik IS NOT NULL LIMIT 1"
        );
        $checkActive->execute(['pemantau' => $pemantauId]);
        $activeOwner = $checkActive->fetchColumn();
        if ($activeOwner) {
            if ((int)$activeOwner === $ownerId) {
                Response::fail('Pemantau ini sudah terhubung dengan akun Anda.');
            }
            Response::fail('Pemantau ini sudah terhubung dengan pengguna lain. Satu pemantau hanya boleh terhubung ke satu pengguna.', 409);
        }

        try {
            $stmt = $pdo->prepare(
                "UPDATE hubungan_pemantau SET id_pemilik = :owner, status = 'active', terhubung_pada = NOW()
                 WHERE kode_undangan = :code AND id_pemilik IS NULL AND status = 'pending'
                 RETURNING id_hubungan_pemantau AS id, id_pemantau"
            );
            $stmt->execute(['owner' => $ownerId, 'code' => $code]);
            $link = $stmt->fetch();
            if (!$link) {
                Response::fail('Kode tidak ditemukan, sudah dipakai, atau sudah tidak aktif.', 404);
            }
            Auth::auditLog($ownerId, 'monitor.connected', 'monitor_link', (int)$link['id']);
            Auth::auditLog((int)$link['id_pemantau'], 'monitor.link_accepted', 'monitor_link', (int)$link['id']);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23505') {
                Response::fail('Pemantau ini sudah memiliki hubungan aktif dengan pengguna lain.', 409);
            }
            throw $ex;
        }
    }

    public function listReportsForOwner(int $userId, int $limit = 30): array
    {
        $stmt = $this->db()->prepare(
            'SELECT r.id_laporan AS id, r.judul AS title, r.keterangan AS description, r.status,
                    r.kategori AS category, r.dibuat_pada AS created_at, u.nama AS reporter_name
             FROM laporan r JOIN pengguna u ON u.id_pengguna = r.id_pelapor
             WHERE r.id_pemilik = :user ORDER BY r.dibuat_pada DESC LIMIT :lim'
        );
        $stmt->bindValue(':user', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function listReportsForOwnerWithEvidenceCount(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT r.id_laporan AS id, r.judul AS title, r.keterangan AS description, r.status,
                    r.catatan_admin AS admin_note, r.dibuat_pada AS created_at,
                    u.nama AS reporter_name, COUNT(re.id_bukti_laporan) AS evidence_count
             FROM laporan r
             JOIN pengguna u ON u.id_pengguna = r.id_pelapor
             LEFT JOIN bukti_laporan re ON re.id_laporan = r.id_laporan
             WHERE r.id_pemilik = :user
             GROUP BY r.id_laporan, u.nama
             ORDER BY r.dibuat_pada DESC'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listReportsByReporter(int $monitorId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT r.id_laporan AS id, r.id_pemilik AS owner_user_id, r.judul AS title, r.keterangan AS description,
                    r.status, r.catatan_admin AS admin_note, r.dibuat_pada AS created_at, owner.nama AS owner_name
             FROM laporan r
             JOIN pengguna owner ON owner.id_pengguna = r.id_pemilik
             WHERE r.id_pelapor = :monitor ORDER BY r.dibuat_pada DESC LIMIT 100'
        );
        $stmt->execute(['monitor' => $monitorId]);
        return $stmt->fetchAll();
    }

    public function getReportForUser(int $reportId, int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_laporan AS id, id_hubungan_pemantau AS monitor_link_id, id_pemilik AS owner_user_id,
                    id_pelapor AS reporter_user_id, id_transaksi AS transaction_id, kategori AS category,
                    judul AS title, keterangan AS description, status, catatan_admin AS admin_note,
                    id_auditor AS audited_by, diaudit_pada AS audited_at, dibuat_pada AS created_at, diperbarui_pada AS updated_at
             FROM laporan WHERE id_laporan = :id AND id_pemilik = :user'
        );
        $stmt->execute(['id' => $reportId, 'user' => $userId]);
        $report = $stmt->fetch();
        if (!$report) {
            Response::fail('Laporan tidak ditemukan.', 404);
        }
        return $report;
    }

    public function createReport(int $monitorId, int $ownerId, int $linkId, ?int $txId, string $title, string $description): int
    {
        if ($txId) {
            $check = $this->db()->prepare('SELECT id_transaksi AS id FROM transaksi WHERE id_transaksi = :tx AND id_pengguna = :owner AND dihapus_pada IS NULL');
            $check->execute(['tx' => $txId, 'owner' => $ownerId]);
            if (!$check->fetchColumn()) {
                Response::fail('Transaksi tidak termasuk data pemilik yang dipantau.', 403);
            }
        }

        $stmt = $this->db()->prepare(
            "INSERT INTO laporan (id_hubungan_pemantau, id_pemilik, id_pelapor, id_transaksi, judul, keterangan, status)
             VALUES (:link, :owner, :reporter, :tx, :title, :description, 'awaiting_evidence')
             RETURNING id_laporan AS id"
        );
        $stmt->execute([
            'link' => $linkId,
            'owner' => $ownerId,
            'reporter' => $monitorId,
            'tx' => $txId,
            'title' => $title,
            'description' => $description,
        ]);
        $id = (int)$stmt->fetchColumn();
        Auth::auditLog($monitorId, 'report.created', 'report', $id);
        return $id;
    }

    public function addEvidence(int $reportId, int $userId, string $originalName, string $storedName, string $mime, int $size, ?string $note): void
    {
        $this->db()->prepare(
            'INSERT INTO bukti_laporan (id_laporan, id_pengunggah, nama_asli, nama_simpan, jenis_mime, ukuran_file, catatan)
             VALUES (:report, :user, :original, :stored, :mime, :size, :note)'
        )->execute([
            'report' => $reportId,
            'user' => $userId,
            'original' => $originalName,
            'stored' => $storedName,
            'mime' => $mime,
            'size' => $size,
            'note' => $note ?: null,
        ]);
        $this->db()->prepare("UPDATE laporan SET status = 'under_review', diperbarui_pada = NOW() WHERE id_laporan = :id")
            ->execute(['id' => $reportId]);
        Auth::auditLog($userId, 'report.evidence_uploaded', 'report', $reportId);
    }

    public function findEvidenceWithReport(int $evidenceId): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT re.id_bukti_laporan AS id, re.id_laporan AS report_id, re.id_pengunggah AS uploaded_by,
                    re.nama_asli AS original_name, re.nama_simpan AS stored_name, re.jenis_mime AS mime_type,
                    re.ukuran_file AS file_size, re.catatan AS note, re.dibuat_pada AS created_at,
                    r.id_pemilik AS owner_user_id, r.id_pelapor AS reporter_user_id
             FROM bukti_laporan re
             JOIN laporan r ON r.id_laporan = re.id_laporan
             WHERE re.id_bukti_laporan = :id'
        );
        $stmt->execute(['id' => $evidenceId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
