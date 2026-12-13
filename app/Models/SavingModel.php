<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;

/**
 * Model target tabungan & alokasi dana terkunci (tabel `tabungan`).
 */
final class SavingModel extends BaseModel
{
    private AccountModel $accounts;

    public function __construct(?AccountModel $accounts = null)
    {
        $this->accounts = $accounts ?? new AccountModel();
    }

    public function listByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            'SELECT id_tabungan AS id, nama AS name, target_nominal AS target_amount,
                    nominal_terkumpul AS current_amount, target_tanggal AS target_date, catatan AS notes, status
             FROM tabungan WHERE id_pengguna = :user ORDER BY dibuat_pada DESC'
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listAllocationsByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT t.id_tabungan AS savings_goal_id, t.id_akun AS account_id, a.nama AS account_name,
                    SUM(CASE WHEN t.jenis = 'lock' THEN t.nominal WHEN t.jenis = 'unlock' THEN -t.nominal ELSE 0 END) AS locked_amount
             FROM transaksi t
             JOIN akun a ON a.id_akun = t.id_akun
             WHERE t.id_pengguna = :user AND t.dihapus_pada IS NULL AND t.id_tabungan IS NOT NULL AND t.jenis IN ('lock','unlock')
             GROUP BY t.id_tabungan, t.id_akun, a.nama
             HAVING SUM(CASE WHEN t.jenis = 'lock' THEN t.nominal WHEN t.jenis = 'unlock' THEN -t.nominal ELSE 0 END) > 0
             ORDER BY a.nama"
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function create(int $userId, array $d): int
    {
        $name = trim((string)($d['name'] ?? ''));
        $target = filter_var($d['target_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $targetDate = trim((string)($d['target_date'] ?? '')) ?: null;

        if ($name === '' || Validation::textLength($name) > 120) {
            Response::fail('Nama target wajib diisi.');
        }
        if ($target === false || $target <= 0) {
            Response::fail('Target tabungan harus lebih dari nol.');
        }
        if ($targetDate && !Validation::validDate($targetDate)) {
            Response::fail('Tanggal target tidak valid.');
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO tabungan (id_pengguna, nama, target_nominal, target_tanggal, catatan)
             VALUES (:user, :name, :target, :date, :notes) RETURNING id_tabungan'
        );
        $stmt->execute([
            'user' => $userId,
            'name' => $name,
            'target' => $target,
            'date' => $targetDate,
            'notes' => trim((string)($d['notes'] ?? '')) ?: null,
        ]);
        $id = (int)$stmt->fetchColumn();
        Auth::auditLog($userId, 'saving.created', 'saving_goal', $id);
        return $id;
    }

    public function contribute(int $userId, int $goalId, int $accountId, mixed $rawAmount): void
    {
        $amount = filter_var($rawAmount, FILTER_VALIDATE_FLOAT);
        if ($amount === false || !is_finite($amount) || $amount <= 0 || $amount > 999999999999 || $accountId <= 0) {
            Response::fail('Pilih akun sumber dan nominal setoran yang valid.');
        }

        $this->transaction(function ($pdo) use ($userId, $goalId, $accountId, $amount): void {
            $goal = $this->lockGoalOwned($pdo, $userId, $goalId);

            $account = $this->accounts->findOwned($userId, $accountId, true);
            if (!empty($account['is_archived'])) {
                Response::fail('Akun sumber sudah diarsipkan.', 409);
            }
            if ((float)$account['balance'] - (float)$account['reserved_balance'] < (float)$amount) {
                Response::fail('Saldo tersedia pada akun tidak mencukupi.', 409);
            }

            $pdo->prepare('UPDATE akun SET saldo = saldo - :amount, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['amount' => $amount, 'id' => $accountId]);
            $pdo->prepare(
                "UPDATE tabungan SET nominal_terkumpul = nominal_terkumpul + :amount,
                 status = CASE WHEN nominal_terkumpul + :amount_check >= target_nominal THEN 'completed' ELSE 'active' END,
                 diperbarui_pada = NOW()
                 WHERE id_tabungan = :id"
            )->execute(['amount' => $amount, 'amount_check' => $amount, 'id' => $goalId]);
            $pdo->prepare(
                "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, id_tabungan, tanggal, sumber)
                 VALUES (:user, 'lock', 'Setoran Tabungan', :description, :amount, :account, :goal, CURRENT_DATE, 'manual')"
            )->execute([
                'user' => $userId,
                'description' => 'Setoran ke ' . $goal['nama'],
                'amount' => $amount,
                'account' => $accountId,
                'goal' => $goalId,
            ]);
        });

        Auth::auditLog($userId, 'saving.contributed', 'saving_goal', $goalId, ['amount' => $amount, 'account_id' => $accountId]);
    }

    public function withdraw(int $userId, int $goalId, int $accountId, mixed $rawAmount): void
    {
        $amount = filter_var($rawAmount, FILTER_VALIDATE_FLOAT);
        if ($amount === false || !is_finite($amount) || $amount <= 0 || $amount > 999999999999 || $accountId <= 0) {
            Response::fail('Pilih akun tujuan dan nominal pencairan yang valid.');
        }

        $this->transaction(function ($pdo) use ($userId, $goalId, $accountId, $amount): void {
            $goal = $this->lockGoalOwned($pdo, $userId, $goalId);

            $account = $this->accounts->findOwned($userId, $accountId, true);
            if (!empty($account['is_archived'])) {
                Response::fail('Akun tujuan pencairan sudah diarsipkan.', 409);
            }
            if ((float)$goal['nominal_terkumpul'] < (float)$amount) {
                Response::fail('Saldo tabungan tidak mencukupi untuk dicairkan.', 409);
            }

            $pdo->prepare('UPDATE akun SET saldo = saldo + :amount, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['amount' => $amount, 'id' => $accountId]);
            $pdo->prepare(
                "UPDATE tabungan SET nominal_terkumpul = nominal_terkumpul - :amount,
                 status = CASE WHEN nominal_terkumpul - :amount_check < target_nominal THEN 'active' ELSE status END,
                 diperbarui_pada = NOW()
                 WHERE id_tabungan = :id"
            )->execute(['amount' => $amount, 'amount_check' => $amount, 'id' => $goalId]);
            $pdo->prepare(
                "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, id_tabungan, tanggal, sumber)
                 VALUES (:user, 'unlock', 'Pencairan Tabungan', :description, :amount, :account, :goal, CURRENT_DATE, 'manual')"
            )->execute([
                'user' => $userId,
                'description' => 'Pencairan dari ' . $goal['nama'],
                'amount' => $amount,
                'account' => $accountId,
                'goal' => $goalId,
            ]);
        });

        Auth::auditLog($userId, 'saving.withdrawn', 'saving_goal', $goalId, ['amount' => $amount, 'account_id' => $accountId]);
    }

    /**
     * Membeli target tabungan ketika saldo terkumpul mencapai atau melebihi target.
     *
     * @return array{purchased_amount: float, remaining_amount: float, status: string}
     */
    public function purchase(int $userId, int $goalId): array
    {
        if ($goalId <= 0) {
            Response::fail('Target tabungan tidak valid.');
        }

        $result = $this->transaction(function ($pdo) use ($userId, $goalId): array {
            $goal = $this->lockGoalOwned($pdo, $userId, $goalId);
            $current = (float)$goal['nominal_terkumpul'];
            $target = (float)$goal['target_nominal'];

            if ($current < $target) {
                Response::fail('Saldo tabungan belum mencapai target untuk dibeli.', 409);
            }

            $updateStmt = $pdo->prepare(
                "UPDATE tabungan
                 SET nominal_terkumpul = nominal_terkumpul - target_nominal,
                     status = CASE WHEN nominal_terkumpul - target_nominal >= target_nominal THEN 'completed' ELSE 'active' END,
                     diperbarui_pada = NOW()
                 WHERE id_tabungan = :id
                 RETURNING nominal_terkumpul AS remaining_amount, status"
            );
            $updateStmt->execute(['id' => $goalId]);
            $updated = $updateStmt->fetch();

            $pdo->prepare(
                "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, id_tabungan, tanggal, sumber)
                 VALUES (:user, 'purchase', 'Pembelian Tabungan', :description, :amount, NULL, :goal, CURRENT_DATE, 'manual')"
            )->execute([
                'user' => $userId,
                'description' => 'Pembelian target ' . $goal['nama'],
                'amount' => $goal['target_nominal'],
                'goal' => $goalId,
            ]);

            return [
                'purchased_amount' => $target,
                'remaining_amount' => (float)($updated['remaining_amount'] ?? 0),
                'status' => (string)($updated['status'] ?? 'active'),
            ];
        });

        Auth::auditLog($userId, 'saving.purchased', 'saving_goal', $goalId, [
            'amount' => $result['purchased_amount'],
            'remaining' => $result['remaining_amount'],
        ]);
        return $result;
    }

    /** @return array<string, mixed> */
    private function lockGoalOwned(\PDO $pdo, int $userId, int $goalId): array
    {
        $goalStmt = $pdo->prepare('SELECT * FROM tabungan WHERE id_tabungan = :id AND id_pengguna = :user FOR UPDATE');
        $goalStmt->execute(['id' => $goalId, 'user' => $userId]);
        $goal = $goalStmt->fetch();
        if (!$goal) {
            Response::fail('Target tabungan tidak ditemukan.', 404);
        }
        return $goal;
    }
}
