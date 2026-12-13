<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;

/**
 * Model transaksi keuangan (tabel `transaksi`) dengan mutasi saldo atomik.
 */
final class TransactionModel extends BaseModel
{
    private AccountModel $accounts;

    public function __construct(?AccountModel $accounts = null)
    {
        $this->accounts = $accounts ?? new AccountModel();
    }

    public function listRecentByUser(int $userId, int $limit = 150): array
    {
        $stmt = $this->db()->prepare(
            'SELECT t.id_transaksi AS id, t.jenis AS type, t.kategori AS category, t.keterangan AS description,
                    t.nominal AS amount, t.id_akun AS account_id, t.id_akun_tujuan AS destination_account_id,
                    t.id_tabungan AS savings_goal_id, t.tanggal AS occurred_at, t.sumber AS source,
                    a.nama AS account_name, da.nama AS destination_account_name, sg.nama AS savings_goal_name
             FROM transaksi t
             LEFT JOIN akun a ON a.id_akun = t.id_akun
             LEFT JOIN akun da ON da.id_akun = t.id_akun_tujuan
             LEFT JOIN tabungan sg ON sg.id_tabungan = t.id_tabungan
             WHERE t.id_pengguna = :user AND t.dihapus_pada IS NULL
             ORDER BY t.tanggal DESC, t.id_transaksi DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':user', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Daftar transaksi dengan filter untuk konsumsi API/MCP.
     *
     * @param array<string, mixed> $filters
     * @return array{items: array, limit: int, offset: int}
     */
    public function listForMcp(int $userId, array $filters = []): array
    {
        $where = ['t.id_pengguna = :user', 't.dihapus_pada IS NULL'];
        $params = ['user' => $userId];

        if (!empty($filters['date_from']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_from'])) {
            $where[] = 't.tanggal >= :date_from';
            $params['date_from'] = (string)$filters['date_from'];
        }
        if (!empty($filters['date_to']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$filters['date_to'])) {
            $where[] = 't.tanggal <= :date_to';
            $params['date_to'] = (string)$filters['date_to'];
        }
        if (!empty($filters['account_id'])) {
            $where[] = 't.id_akun = :account';
            $params['account'] = (int)$filters['account_id'];
        }
        if (!empty($filters['type']) && in_array((string)$filters['type'], ['income', 'expense', 'transfer', 'opening', 'lock', 'unlock', 'purchase'], true)) {
            $where[] = 't.jenis = :type';
            $params['type'] = (string)$filters['type'];
        }
        if (!empty($filters['category'])) {
            $where[] = 't.kategori = :category';
            $params['category'] = (string)$filters['category'];
        }

        $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $sql = 'SELECT t.id_transaksi AS id, t.jenis AS type, t.kategori AS category, t.keterangan AS description,
                       t.nominal AS amount, t.id_akun AS account_id, t.id_akun_tujuan AS destination_account_id,
                       t.id_tabungan AS savings_goal_id, t.tanggal AS occurred_at, t.sumber AS source,
                       a.nama AS account_name, da.nama AS destination_account_name, sg.nama AS savings_goal_name
                FROM transaksi t
                LEFT JOIN akun a ON a.id_akun = t.id_akun
                LEFT JOIN akun da ON da.id_akun = t.id_akun_tujuan
                LEFT JOIN tabungan sg ON sg.id_tabungan = t.id_tabungan
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY t.tanggal DESC, t.id_transaksi DESC
                LIMIT :lim OFFSET :off';
        $stmt = $this->db()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, \PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'limit' => $limit, 'offset' => $offset];
    }

    /** @return array<string, mixed>|null */
    public function findOwned(int $userId, int $id): ?array
    {
        $stmt = $this->db()->prepare(
            'SELECT t.id_transaksi AS id, t.jenis AS type, t.kategori AS category, t.keterangan AS description,
                    t.nominal AS amount, t.id_akun AS account_id, t.id_akun_tujuan AS destination_account_id,
                    t.id_tabungan AS savings_goal_id, t.tanggal AS occurred_at, t.sumber AS source,
                    a.nama AS account_name, da.nama AS destination_account_name, sg.nama AS savings_goal_name
             FROM transaksi t
             LEFT JOIN akun a ON a.id_akun = t.id_akun
             LEFT JOIN akun da ON da.id_akun = t.id_akun_tujuan
             LEFT JOIN tabungan sg ON sg.id_tabungan = t.id_tabungan
             WHERE t.id_transaksi = :id AND t.id_pengguna = :user AND t.dihapus_pada IS NULL'
        );
        $stmt->execute(['id' => $id, 'user' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function monthlyTotals(int $userId): array
    {
        $income = $this->db()->prepare(
            "SELECT COALESCE(SUM(nominal),0) FROM transaksi
             WHERE id_pengguna = :user AND jenis = 'income' AND dihapus_pada IS NULL
               AND date_trunc('month', tanggal) = date_trunc('month', CURRENT_DATE)"
        );
        $income->execute(['user' => $userId]);

        $expense = $this->db()->prepare(
            "SELECT COALESCE(SUM(nominal),0) FROM transaksi
             WHERE id_pengguna = :user AND jenis = 'expense' AND dihapus_pada IS NULL
               AND date_trunc('month', tanggal) = date_trunc('month', CURRENT_DATE)"
        );
        $expense->execute(['user' => $userId]);

        return [
            'income_month' => (float)$income->fetchColumn(),
            'expense_month' => (float)$expense->fetchColumn(),
        ];
    }

    public function create(int $userId, array $data): int
    {
        $type = $data['type'] ?? '';
        $amount = filter_var($data['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $accountId = (int)($data['account_id'] ?? 0);
        $destinationId = isset($data['destination_account_id']) ? (int)$data['destination_account_id'] : null;
        $date = (string)($data['occurred_at'] ?? date('Y-m-d'));
        $category = Validation::normalizeCategory((string)($data['category'] ?? 'Lainnya'), (string)$type);
        $description = trim((string)($data['description'] ?? ''));

        if (Validation::textLength($category) > 100 || Validation::textLength($description) > 2000) {
            Response::fail('Kategori atau keterangan transaksi terlalu panjang.');
        }
        $source = (string)($data['source'] ?? 'manual');
        if (!in_array($source, ['manual', 'ai_text', 'ai_voice', 'import'], true)) {
            $source = 'manual';
        }
        if (!in_array($type, ['income', 'expense', 'transfer'], true)) {
            Response::fail('Jenis transaksi tidak valid.');
        }
        if ($amount === false || $amount <= 0 || $amount > 999999999999) {
            Response::fail('Nominal transaksi harus lebih dari nol.');
        }
        if ($accountId <= 0) {
            Response::fail('Pilih akun transaksi.');
        }
        if (!Validation::validDate($date)) {
            Response::fail('Tanggal transaksi tidak valid.');
        }

        $id = $this->transaction(function ($pdo) use ($userId, $type, $amount, $accountId, $destinationId, $date, $category, $description, $source): int {
            $account = $this->accounts->findOwned($userId, $accountId, true);
            if ($type === 'transfer') {
                if (!$destinationId || $destinationId === $accountId) {
                    Response::fail('Akun tujuan transfer harus berbeda.');
                }
                $this->accounts->findOwned($userId, $destinationId, true);
                if ((float)$account['balance'] - (float)$account['reserved_balance'] < (float)$amount) {
                    Response::fail('Saldo tersedia tidak mencukupi setelah dana tabungan yang dikunci dihitung.', 409);
                }
                $pdo->prepare('UPDATE akun SET saldo = saldo - :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $accountId]);
                $pdo->prepare('UPDATE akun SET saldo = saldo + :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $destinationId]);
            } elseif ($type === 'income') {
                $pdo->prepare('UPDATE akun SET saldo = saldo + :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $accountId]);
            } else {
                if ((float)$account['balance'] - (float)$account['reserved_balance'] < (float)$amount) {
                    Response::fail('Saldo tersedia tidak mencukupi setelah dana tabungan yang dikunci dihitung.', 409);
                }
                $pdo->prepare('UPDATE akun SET saldo = saldo - :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $accountId]);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, id_akun_tujuan, tanggal, sumber)
                 VALUES (:user, :type, :category, :description, :amount, :account, :destination, :date, :source)
                 RETURNING id_transaksi AS id'
            );
            $stmt->execute([
                'user' => $userId,
                'type' => $type,
                'category' => $category ?: 'Lainnya',
                'description' => $description ?: null,
                'amount' => $amount,
                'account' => $accountId,
                'destination' => $type === 'transfer' ? $destinationId : null,
                'date' => $date,
                'source' => $source,
            ]);
            return (int)$stmt->fetchColumn();
        });

        Auth::auditLog($userId, 'transaction.created', 'transaction', $id, ['type' => $type, 'amount' => $amount]);
        return $id;
    }

    public function update(int $userId, int $id, array $d): void
    {
        $type = (string)($d['type'] ?? '');
        $amount = filter_var($d['amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $accountId = (int)($d['account_id'] ?? 0);
        $destinationId = !empty($d['destination_account_id']) ? (int)$d['destination_account_id'] : null;
        $category = Validation::normalizeCategory((string)($d['category'] ?? 'Lainnya'), $type);
        $description = trim((string)($d['description'] ?? ''));
        $date = (string)($d['occurred_at'] ?? date('Y-m-d'));

        if (!in_array($type, ['income', 'expense', 'transfer'], true)) {
            Response::fail('Jenis transaksi tidak valid.');
        }
        if ($amount === false || $amount <= 0) {
            Response::fail('Nominal harus lebih dari nol.');
        }
        if ($accountId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !strtotime($date)) {
            Response::fail('Akun atau tanggal tidak valid.');
        }
        if ($type === 'transfer' && (!$destinationId || $destinationId === $accountId)) {
            Response::fail('Pilih akun tujuan transfer yang berbeda.');
        }

        $this->transaction(function ($pdo) use ($userId, $id, $type, $amount, $accountId, $destinationId, $category, $description, $date): void {
            $stmt = $pdo->prepare('SELECT * FROM transaksi WHERE id_transaksi = :id AND id_pengguna = :user AND dihapus_pada IS NULL FOR UPDATE');
            $stmt->execute(['id' => $id, 'user' => $userId]);
            $old = $stmt->fetch();
            if (!$old) {
                Response::fail('Transaksi tidak ditemukan.', 404);
            }
            if (!in_array($old['jenis'], ['income', 'expense', 'transfer'], true)) {
                Response::fail('Transaksi saldo awal dan mutasi tabungan tidak dapat diedit. Batalkan hanya jika belum digunakan.', 409);
            }
            $this->assertNotLinked($pdo, $id, $old);
            if (Validation::textLength($category) > 100 || Validation::textLength($description) > 2000 || !Validation::validDate($date)) {
                Response::fail('Kategori, keterangan, atau tanggal tidak valid.');
            }

            $oldAccountId = (int)($old['id_akun'] ?? 0);
            $oldDestId = !empty($old['id_akun_tujuan']) ? (int)$old['id_akun_tujuan'] : null;

            $this->adjustBalance($userId, $old['jenis'], (float)$old['nominal'], $oldAccountId, $oldDestId, true);
            $this->adjustBalance($userId, $type, (float)$amount, $accountId, $destinationId, false);

            $pdo->prepare(
                'UPDATE transaksi SET jenis = :type, kategori = :category, keterangan = :description,
                 nominal = :amount, id_akun = :account, id_akun_tujuan = :destination, tanggal = :date, diperbarui_pada = NOW()
                 WHERE id_transaksi = :id AND id_pengguna = :user'
            )->execute([
                'type' => $type,
                'category' => $category ?: 'Lainnya',
                'description' => $description ?: null,
                'amount' => $amount,
                'account' => $accountId,
                'destination' => $type === 'transfer' ? $destinationId : null,
                'date' => $date,
                'id' => $id,
                'user' => $userId,
            ]);
        });

        Auth::auditLog($userId, 'transaction.updated', 'transaction', $id);
    }

    public function softDelete(int $userId, int $id): void
    {
        $this->transaction(function ($pdo) use ($userId, $id): void {
            $stmt = $pdo->prepare('SELECT * FROM transaksi WHERE id_transaksi = :id AND id_pengguna = :user AND dihapus_pada IS NULL FOR UPDATE');
            $stmt->execute(['id' => $id, 'user' => $userId]);
            $tx = $stmt->fetch();
            if (!$tx) {
                Response::fail('Transaksi tidak ditemukan.', 404);
            }
            $this->assertNotLinked($pdo, $id, $tx);

            $txAccountId = !empty($tx['id_akun']) ? (int)$tx['id_akun'] : null;
            $txDestId = !empty($tx['id_akun_tujuan']) ? (int)$tx['id_akun_tujuan'] : null;
            $txGoalId = !empty($tx['id_tabungan']) ? (int)$tx['id_tabungan'] : null;
            $amount = (float)$tx['nominal'];

            if ($tx['jenis'] === 'purchase') {
                if ($txGoalId === null) {
                    Response::fail('Pembelian tabungan tidak memiliki target tabungan yang valid.', 409);
                }
                $goalStmt = $pdo->prepare('SELECT id_tabungan FROM tabungan WHERE id_tabungan = :goal AND id_pengguna = :user FOR UPDATE');
                $goalStmt->execute(['goal' => $txGoalId, 'user' => $userId]);
                if ($goalStmt->fetchColumn() === false) {
                    Response::fail('Target tabungan tidak ditemukan; pembelian tidak dapat dibatalkan.', 409);
                }
                $updateGoal = $pdo->prepare(
                    "UPDATE tabungan SET nominal_terkumpul = nominal_terkumpul + :amount,
                     status = CASE WHEN nominal_terkumpul + :amount_check >= target_nominal THEN 'completed' ELSE 'active' END,
                     diperbarui_pada = NOW() WHERE id_tabungan = :id AND id_pengguna = :user"
                );
                $updateGoal->execute(['amount' => $amount, 'amount_check' => $amount, 'id' => $txGoalId, 'user' => $userId]);
            } else {
                if ($txAccountId === null) {
                    Response::fail('Akun transaksi tidak valid.', 409);
                }
                $acc = $this->accounts->findOwned($userId, $txAccountId, true);

                if ($tx['jenis'] === 'income') {
                    if ((float)$acc['balance'] - $amount < (float)$acc['reserved_balance']) {
                        Response::fail('Pemasukan tidak dapat dibatalkan karena dana terkait sudah dikunci untuk tabungan.', 409);
                    }
                    $pdo->prepare('UPDATE akun SET saldo = saldo - :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $acc['id']]);
                } elseif ($tx['jenis'] === 'expense') {
                    $pdo->prepare('UPDATE akun SET saldo = saldo + :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $acc['id']]);
                } elseif ($tx['jenis'] === 'transfer') {
                    $dest = $this->accounts->findOwned($userId, (int)$txDestId, true);
                    if ((float)$dest['balance'] - (float)$dest['reserved_balance'] < $amount) {
                        Response::fail('Transfer tidak dapat dibatalkan karena dana di akun tujuan sudah digunakan atau dikunci.', 409);
                    }
                    $pdo->prepare('UPDATE akun SET saldo = saldo + :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $txAccountId]);
                    $pdo->prepare('UPDATE akun SET saldo = saldo - :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $txDestId]);
                } elseif ($tx['jenis'] === 'opening') {
                    if ((float)$acc['balance'] - $amount < (float)$acc['reserved_balance']) {
                        Response::fail('Saldo awal tidak dapat dibatalkan karena sebagian dana sudah digunakan atau dikunci.', 409);
                    }
                    $pdo->prepare('UPDATE akun SET saldo = saldo - :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $acc['id']]);
                } elseif ($tx['jenis'] === 'lock') {
                    $goalStmt = $pdo->prepare('SELECT nominal_terkumpul FROM tabungan WHERE id_tabungan = :goal AND id_pengguna = :user FOR UPDATE');
                    $goalStmt->execute(['goal' => $txGoalId, 'user' => $userId]);
                    $goal = $goalStmt->fetch();
                    if (!$goal || (float)$goal['nominal_terkumpul'] < $amount) {
                        Response::fail('Setoran ini sudah digunakan atau tidak dapat dibatalkan.', 409);
                    }
                    $pdo->prepare('UPDATE akun SET saldo = saldo + :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $acc['id']]);
                    $pdo->prepare(
                        "UPDATE tabungan SET nominal_terkumpul = nominal_terkumpul - :amount,
                         status = CASE WHEN nominal_terkumpul - :amount_check < target_nominal THEN 'active' ELSE status END,
                         diperbarui_pada = NOW() WHERE id_tabungan = :id"
                    )->execute(['amount' => $amount, 'amount_check' => $amount, 'id' => $txGoalId]);
                } elseif ($tx['jenis'] === 'unlock') {
                    if ($txGoalId === null) {
                        Response::fail('Pencairan tabungan tidak memiliki tujuan yang valid.', 409);
                    }
                    $goalStmt = $pdo->prepare('SELECT id_tabungan FROM tabungan WHERE id_tabungan = :goal AND id_pengguna = :user FOR UPDATE');
                    $goalStmt->execute(['goal' => $txGoalId, 'user' => $userId]);
                    if ($goalStmt->fetchColumn() === false) {
                        Response::fail('Target tabungan tidak ditemukan; pencairan tidak dapat dibatalkan.', 409);
                    }
                    if ((float)$acc['balance'] - (float)$acc['reserved_balance'] < $amount) {
                        Response::fail('Pencairan tidak dapat dibatalkan karena saldo akun sudah digunakan.', 409);
                    }
                    $pdo->prepare('UPDATE akun SET saldo = saldo - :amount, diperbarui_pada = NOW() WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $acc['id']]);
                    $updateGoal = $pdo->prepare(
                        "UPDATE tabungan SET nominal_terkumpul = nominal_terkumpul + :amount,
                         status = CASE WHEN nominal_terkumpul + :amount_check >= target_nominal THEN 'completed' ELSE status END,
                         diperbarui_pada = NOW() WHERE id_tabungan = :id AND id_pengguna = :user"
                    );
                    $updateGoal->execute(['amount' => $amount, 'amount_check' => $amount, 'id' => $txGoalId, 'user' => $userId]);
                    if ($updateGoal->rowCount() === 0) {
                        Response::fail('Gagal memulihkan saldo tabungan.', 409);
                    }
                }
            }

            $pdo->prepare('UPDATE transaksi SET dihapus_pada = NOW(), diperbarui_pada = NOW() WHERE id_transaksi = :id')
                ->execute(['id' => $id]);
        });

        Auth::auditLog($userId, 'transaction.deleted', 'transaction', $id);
    }

    public function adjustBalance(int $userId, string $type, float $amount, int $accountId, ?int $destinationId, bool $reverse = false): void
    {
        $pdo = $this->db();
        $account = $this->accounts->findOwned($userId, $accountId, true);
        $signed = $reverse ? -1 : 1;

        if ($type === 'income') {
            if ($reverse && (float)$account['balance'] - $amount < (float)$account['reserved_balance']) {
                Response::fail('Transaksi tidak dapat diubah karena sebagian dana sudah dikunci untuk tabungan.', 409);
            }
            $pdo->prepare('UPDATE akun SET saldo = saldo + :delta, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['delta' => $amount * $signed, 'id' => $accountId]);
        } elseif ($type === 'expense') {
            if (!$reverse && (float)$account['balance'] - (float)$account['reserved_balance'] < $amount) {
                Response::fail('Saldo tersedia tidak mencukupi.', 409);
            }
            $pdo->prepare('UPDATE akun SET saldo = saldo - :delta, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['delta' => $amount * $signed, 'id' => $accountId]);
        } elseif ($type === 'transfer') {
            if (!$destinationId || $destinationId === $accountId) {
                Response::fail('Akun tujuan transfer harus berbeda.');
            }
            $destination = $this->accounts->findOwned($userId, $destinationId, true);
            if (!$reverse && (float)$account['balance'] - (float)$account['reserved_balance'] < $amount) {
                Response::fail('Saldo tersedia untuk transfer tidak mencukupi.', 409);
            }
            if ($reverse && (float)$destination['balance'] - (float)$destination['reserved_balance'] < $amount) {
                Response::fail('Transfer tidak dapat dibatalkan karena dana di akun tujuan sudah digunakan atau dikunci untuk tabungan.', 409);
            }
            $pdo->prepare('UPDATE akun SET saldo = saldo - :delta, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['delta' => $amount * $signed, 'id' => $accountId]);
            $pdo->prepare('UPDATE akun SET saldo = saldo + :delta, diperbarui_pada = NOW() WHERE id_akun = :id')
                ->execute(['delta' => $amount * $signed, 'id' => $destinationId]);
        } else {
            Response::fail('Jenis transaksi khusus tidak dapat diubah dengan editor transaksi.');
        }
    }

    /**
     * Transaksi yang berasal dari pembayaran hutang/piutang atau transaksi investasi
     * tidak boleh diedit/dibatalkan langsung — akan merusak sisa hutang/posisi aset.
     *
     * @param array<string, mixed> $row
     */
    private function assertNotLinked(\PDO $pdo, int $id, array $row): void
    {
        if (!empty($row['id_hutang_piutang'])) {
            Response::fail('Transaksi pembayaran hutang/piutang tidak dapat diubah atau dibatalkan langsung.', 409);
        }
        $stmt = $pdo->prepare('SELECT 1 FROM transaksi_investasi WHERE id_transaksi_kas = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        if ($stmt->fetchColumn() !== false) {
            Response::fail('Transaksi investasi tidak dapat diubah atau dibatalkan langsung.', 409);
        }
    }
}
