<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;

/**
 * Model catatan hutang dan piutang (tabel `hutang_piutang`).
 */
final class DebtModel extends BaseModel
{
    private AccountModel $accounts;

    public function __construct(?AccountModel $accounts = null)
    {
        $this->accounts = $accounts ?? new AccountModel();
    }

    public function listByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT id_hutang_piutang AS id, jenis_hutang AS debt_type, nama_orang AS person_name,
                    keterangan AS description, total_nominal AS total_amount, sisa_nominal AS remaining_amount,
                    jatuh_tempo AS due_date,
                    CASE WHEN status = 'settled' THEN 'settled' WHEN jatuh_tempo < CURRENT_DATE THEN 'overdue' ELSE 'active' END AS status
             FROM hutang_piutang WHERE id_pengguna = :user ORDER BY jatuh_tempo NULLS LAST, dibuat_pada DESC"
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function create(int $userId, array $d): int
    {
        $kind = (string)($d['debt_type'] ?? 'payable');
        $person = trim((string)($d['person_name'] ?? ''));
        $description = trim((string)($d['description'] ?? ''));
        $amount = filter_var($d['total_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $dueDate = trim((string)($d['due_date'] ?? '')) ?: null;

        if (!in_array($kind, ['payable', 'receivable'], true)) {
            Response::fail('Jenis hutang tidak valid.');
        }
        if ($person === '' || Validation::textLength($person) > 120) {
            Response::fail('Nama pihak terkait wajib diisi.');
        }
        if ($description !== '' && Validation::textLength($description) > 2000) {
            Response::fail('Keterangan terlalu panjang.');
        }
        if ($dueDate && !Validation::validDate($dueDate)) {
            Response::fail('Tanggal jatuh tempo tidak valid.');
        }
        if ($amount === false || $amount <= 0) {
            Response::fail('Nominal hutang/piutang tidak valid.');
        }

        $stmt = $this->db()->prepare(
            'INSERT INTO hutang_piutang (id_pengguna, jenis_hutang, nama_orang, keterangan, total_nominal, sisa_nominal, jatuh_tempo)
             VALUES (:user, :type, :person, :description, :total_amount, :remaining_amount, :due) RETURNING id_hutang_piutang'
        );
        $stmt->execute([
            'user' => $userId,
            'type' => $kind,
            'person' => $person,
            'description' => $description ?: null,
            'total_amount' => $amount,
            'remaining_amount' => $amount,
            'due' => $dueDate,
        ]);
        $id = (int)$stmt->fetchColumn();
        Auth::auditLog($userId, 'debt.created', 'debt', $id);
        return $id;
    }

    public function recordPayment(int $userId, int $debtId, int $accountId, mixed $rawAmount): void
    {
        $amount = filter_var($rawAmount, FILTER_VALIDATE_FLOAT);
        if ($amount === false || $amount <= 0) {
            Response::fail('Nominal pembayaran tidak valid.');
        }

        $this->transaction(function ($pdo) use ($userId, $debtId, $accountId, $amount): void {
            $stmt = $pdo->prepare('SELECT * FROM hutang_piutang WHERE id_hutang_piutang = :id AND id_pengguna = :user FOR UPDATE');
            $stmt->execute(['id' => $debtId, 'user' => $userId]);
            $debt = $stmt->fetch();
            if (!$debt) {
                Response::fail('Data hutang/piutang tidak ditemukan.', 404);
            }
            if ($amount > (float)$debt['sisa_nominal']) {
                Response::fail('Pembayaran melebihi sisa hutang/piutang.');
            }

            $account = $this->accounts->findOwned($userId, $accountId, true);
            if ($debt['jenis_hutang'] === 'payable') {
                if ((float)$account['balance'] - (float)$account['reserved_balance'] < (float)$amount) {
                    Response::fail('Saldo tersedia tidak mencukupi untuk membayar hutang.', 409);
                }
                $pdo->prepare('UPDATE akun SET saldo = saldo - :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $accountId]);
            } else {
                $pdo->prepare('UPDATE akun SET saldo = saldo + :amount WHERE id_akun = :id')->execute(['amount' => $amount, 'id' => $accountId]);
            }

            $remaining = (float)$debt['sisa_nominal'] - $amount;
            $pdo->prepare(
                "UPDATE hutang_piutang SET sisa_nominal = :remaining,
                 status = CASE WHEN CAST(:remaining_check AS NUMERIC) <= 0 THEN 'settled' WHEN jatuh_tempo < CURRENT_DATE THEN 'overdue' ELSE 'active' END,
                 diperbarui_pada = NOW()
                 WHERE id_hutang_piutang = :id"
            )->execute(['remaining' => $remaining, 'remaining_check' => $remaining, 'id' => $debtId]);

            $type = $debt['jenis_hutang'] === 'payable' ? 'expense' : 'income';
            $pdo->prepare(
                "INSERT INTO transaksi (id_pengguna, jenis, kategori, keterangan, nominal, id_akun, tanggal, sumber, id_hutang_piutang)
                 VALUES (:user, :type, :category, :description, :amount, :account, CURRENT_DATE, 'manual', :debt)"
            )->execute([
                'user' => $userId,
                'type' => $type,
                'category' => $debt['jenis_hutang'] === 'payable' ? 'Pembayaran Hutang' : 'Penerimaan Piutang',
                'description' => 'Pembayaran: ' . $debt['nama_orang'],
                'amount' => $amount,
                'account' => $accountId,
                'debt' => $debtId,
            ]);
        });

        Auth::auditLog($userId, 'debt.payment', 'debt', $debtId, ['amount' => $amount]);
    }
}
