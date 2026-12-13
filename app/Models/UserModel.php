<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Response;
use PDOException;

/**
 * Model pengguna (tabel `pengguna`).
 */
final class UserModel extends BaseModel
{
    public function findByEmailForAuth(string $email): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_pengguna AS id, nama AS name, email, kata_sandi_hash AS password_hash, peran AS role, status, terkunci_sampai AS locked_until
             FROM pengguna WHERE email = :email'
        );
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByEmailBasic(string $email): ?array
    {
        $stmt = $this->db()->prepare('SELECT id_pengguna AS id, nama AS name, status FROM pengguna WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function register(string $name, string $email, string $password, string $role): int
    {
        try {
            return $this->transaction(function ($pdo) use ($name, $email, $password, $role): int {
                $stmt = $pdo->prepare(
                    'INSERT INTO pengguna (nama, email, kata_sandi_hash, peran)
                     VALUES (:name, :email, :hash, :role) RETURNING id_pengguna AS id'
                );
                $stmt->execute([
                    'name' => $name,
                    'email' => $email,
                    'hash' => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ]);
                $id = (int)$stmt->fetchColumn();

                $pdo->prepare(
                    "INSERT INTO akun (id_pengguna, nama, jenis_akun, saldo, ikon)
                     VALUES (:user1, 'Tunai', 'cash', 0, 'bi-cash'), (:user2, 'Rekening Bank', 'bank', 0, 'bi-bank')"
                )->execute(['user1' => $id, 'user2' => $id]);

                return $id;
            });
        } catch (PDOException $e) {
            if ($e->getCode() === '23505') {
                Response::fail('Email sudah digunakan.', 409);
            }
            throw $e;
        }
    }

    public function recordLogin(int $userId): void
    {
        // Jangan mengaktifkan akun yang masih dalam masa penangguhan aktif.
        $this->db()->prepare(
            "UPDATE pengguna SET
                status = CASE WHEN (terkunci_sampai IS NULL OR terkunci_sampai <= NOW()) THEN 'active' ELSE status END,
                login_terakhir_pada = NOW()
             WHERE id_pengguna = :id"
        )->execute(['id' => $userId]);
    }

    public function updateName(int $userId, string $name): void
    {
        $this->db()->prepare('UPDATE pengguna SET nama = :name, diperbarui_pada = NOW() WHERE id_pengguna = :id')
            ->execute(['name' => $name, 'id' => $userId]);
    }

    public function updatePasswordByEmail(string $email, string $password): int
    {
        $stmt = $this->db()->prepare(
            'UPDATE pengguna SET kata_sandi_hash = :hash, diperbarui_pada = NOW()
             WHERE email = :email RETURNING id_pengguna AS id'
        );
        $stmt->execute([
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'email' => $email,
        ]);
        return (int)$stmt->fetchColumn();
    }
}
