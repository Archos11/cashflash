<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;

/**
 * Model akun rekening kas, bank, dan e-wallet (tabel `akun`).
 */
final class AccountModel extends BaseModel
{
    public function listActiveByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_akun AS id, nama AS name, jenis_akun AS account_type, saldo AS balance,
                    saldo_terkunci AS reserved_balance, nomor_akun AS account_number, ikon AS icon, diarsipkan AS is_archived
             FROM akun WHERE id_pengguna = :user AND diarsipkan = FALSE ORDER BY id_akun'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listActiveNamesByUser(int $userId): array
    {
        $stmt = $this->db()->prepare('SELECT nama FROM akun WHERE id_pengguna = :user AND diarsipkan = FALSE');
        $stmt->execute(['user' => $userId]);
        return array_column($stmt->fetchAll(), 'nama');
    }

    public function findOwned(int $userId, int $accountId, bool $lock = false): array
    {
        $sql = 'SELECT id_akun AS id, id_pengguna AS user_id, nama AS name, jenis_akun AS account_type,
                       saldo AS balance, saldo_terkunci AS reserved_balance, nomor_akun AS account_number,
                       ikon AS icon, diarsipkan AS is_archived, dibuat_pada AS created_at, diperbarui_pada AS updated_at
                FROM akun WHERE id_akun = :id AND id_pengguna = :user';
        if ($lock) {
            $sql .= ' FOR UPDATE';
        }
        $stmt = $this->db()->prepare($sql);
        $stmt->execute(['id' => $accountId, 'user' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::fail('Akun tidak ditemukan atau bukan milik Anda.', 404);
        }
        return $row;
    }

    public function findIdByName(int $userId, string $name): int
    {
        $stmt = $this->db()->prepare(
            'SELECT id_akun AS id FROM akun WHERE id_pengguna = :user AND LOWER(nama) = LOWER(:name) AND diarsipkan = FALSE LIMIT 1'
        );
        $stmt->execute(['user' => $userId, 'name' => $name]);
        return (int)$stmt->fetchColumn();
    }

    public function findFirstActiveId(int $userId): int
    {
        $stmt = $this->db()->prepare(
            'SELECT id_akun AS id FROM akun WHERE id_pengguna = :user AND diarsipkan = FALSE ORDER BY id_akun LIMIT 1'
        );
        $stmt->execute(['user' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public function save(int $userId, array $d): int
    {
        $name = trim((string)($d['name'] ?? ''));
        $type = (string)($d['account_type'] ?? 'cash');
        if ($name === '' || Validation::textLength($name) > 100) {
            Response::fail('Nama akun wajib diisi (maksimal 100 karakter).');
        }
        if (!in_array($type, ['cash', 'bank', 'ewallet', 'other'], true)) {
            Response::fail('Jenis akun tidak valid.');
        }

        if (!empty($d['id'])) {
            $stmt = $this->db()->prepare(
                'UPDATE akun SET nama = :name, jenis_akun = :type, nomor_akun = :number, diperbarui_pada = NOW()
                 WHERE id_akun = :id AND id_pengguna = :user AND diarsipkan = FALSE'
            );
            $stmt->execute([
                'name' => $name,
                'type' => $type,
                'number' => trim((string)($d['account_number'] ?? '')) ?: null,
                'id' => (int)$d['id'],
                'user' => $userId,
            ]);
            if (!$stmt->rowCount()) {
                Response::fail('Akun tidak ditemukan.', 404);
            }
            $id = (int)$d['id'];
        } else {
            $balance = filter_var($d['balance'] ?? 0, FILTER_VALIDATE_FLOAT);
            if ($balance === false || $balance < 0 || $balance > 999999999999) {
                Response::fail('Saldo awal tidak valid.');
            }
            $id = $this->transaction(function ($pdo) use ($userId, $name, $type, $balance, $d): int {
                $stmt = $pdo->prepare(
                    'INSERT INTO akun (id_pengguna, nama, jenis_akun, saldo, nomor_akun)
                     VALUES (:user, :name, :type, :balance, :number) RETURNING id_akun'
                );
                $stmt->execute([
                    'user' => $userId,
                    'name' => $name,
                    'type' => $type,
                    'balance' => $balance,
                    'number' => trim((string)($d['account_number'] ?? '')) ?: null,
                ]);
                $newId = (int)$stmt->fetchColumn();
                if ($balance > 0) {
                    $pdo->prepare(
                        "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, tanggal, sumber)
                         VALUES (:user, 'opening', 'Saldo Awal', 'Saldo awal saat akun dibuat', :amount, :account, CURRENT_DATE, 'manual')"
                    )->execute(['user' => $userId, 'amount' => $balance, 'account' => $newId]);
                }
                return $newId;
            });
        }

        Auth::auditLog($userId, 'account.saved', 'account', $id);
        return $id;
    }

    public function archive(int $userId, int $accountId): void
    {
        $stmt = $this->db()->prepare(
            'SELECT COUNT(*) FROM transaksi WHERE id_pengguna = :user AND dihapus_pada IS NULL AND (id_akun = :source_id OR id_akun_tujuan = :destination_id)'
        );
        $stmt->execute(['user' => $userId, 'source_id' => $accountId, 'destination_id' => $accountId]);
        if ((int)$stmt->fetchColumn() > 0) {
            Response::fail('Akun memiliki riwayat transaksi. Akun hanya dapat diarsipkan setelah riwayatnya dipindahkan.');
        }

        $this->db()->prepare('UPDATE akun SET diarsipkan = TRUE, diperbarui_pada = NOW() WHERE id_akun = :id AND id_pengguna = :user')
            ->execute(['id' => $accountId, 'user' => $userId]);
        Auth::auditLog($userId, 'account.archived', 'account', $accountId);
    }

    public static function totalBalance(array $accounts): float
    {
        return array_reduce($accounts, static fn(float $sum, array $row): float => $sum + (float)$row['balance'], 0.0);
    }
}
