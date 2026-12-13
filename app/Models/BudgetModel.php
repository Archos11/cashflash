<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Response;
use App\Core\Validation;

/**
 * Model anggaran bulanan (tabel `anggaran`).
 */
final class BudgetModel extends BaseModel
{
    public function listRecentByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT id_anggaran AS id, bulan AS month, kategori AS category, batas_nominal AS limit_amount
             FROM anggaran
             WHERE id_pengguna = :user
               AND bulan >= (date_trunc('month', CURRENT_DATE) - INTERVAL '23 months')::date
               AND bulan <= date_trunc('month', CURRENT_DATE)::date
             ORDER BY bulan DESC, kategori"
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function listSpendByUser(int $userId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT date_trunc('month', tanggal)::date AS month, kategori AS category,
                    SUM(CASE WHEN jenis = 'expense' THEN nominal WHEN jenis = 'income' AND kategori = 'Investasi' THEN -nominal ELSE 0 END) AS spent
             FROM transaksi
             WHERE id_pengguna = :user AND dihapus_pada IS NULL
               AND tanggal >= (date_trunc('month', CURRENT_DATE) - INTERVAL '23 months')::date
             GROUP BY date_trunc('month', tanggal)::date, kategori
             ORDER BY month DESC, kategori"
        );
        $stmt->execute(['user' => $userId]);
        return $stmt->fetchAll();
    }

    public function save(int $userId, array $d): int
    {
        $category = Validation::normalizeCategory((string)($d['category'] ?? ''));
        $amount = filter_var($d['limit_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $month = (string)($d['month'] ?? date('Y-m-01'));

        if ($category === '' || Validation::textLength($category) > 100) {
            Response::fail('Kategori wajib diisi.');
        }
        if ($amount === false || $amount < 0) {
            Response::fail('Nominal anggaran tidak valid.');
        }
        if (!Validation::validDate($month)) {
            Response::fail('Bulan tidak valid.');
        }

        $month = date('Y-m-01', strtotime($month));
        $stmt = $this->db()->prepare(
            'INSERT INTO anggaran (id_pengguna, bulan, kategori, batas_nominal)
             VALUES (:user, :month, :category, :amount)
             ON CONFLICT (id_pengguna, bulan, kategori)
             DO UPDATE SET batas_nominal = EXCLUDED.batas_nominal, diperbarui_pada = NOW()
             RETURNING id_anggaran'
        );
        $stmt->execute(['user' => $userId, 'month' => $month, 'category' => $category, 'amount' => $amount]);
        $id = (int)$stmt->fetchColumn();
        Auth::auditLog($userId, 'budget.saved', 'budget', $id, ['category' => $category, 'month' => $month]);
        return $id;
    }

    public function copyPreviousMonth(int $userId, string $month): int
    {
        if (!Validation::validDate($month)) {
            Response::fail('Bulan target tidak valid.');
        }
        $target = date('Y-m-01', strtotime($month));
        $previous = date('Y-m-01', strtotime($target . ' -1 month'));

        $stmt = $this->db()->prepare(
            'INSERT INTO anggaran (id_pengguna, bulan, kategori, batas_nominal)
             SELECT :user, :target_month, source.kategori, source.batas_nominal
             FROM anggaran source
             WHERE source.id_pengguna = :source_user AND source.bulan = :previous_month
               AND NOT EXISTS (
                   SELECT 1 FROM anggaran existing_target
                   WHERE existing_target.id_pengguna = :target_user
                     AND existing_target.bulan = :target_month_check
                     AND existing_target.kategori = source.kategori
               )
             ON CONFLICT (id_pengguna, bulan, kategori) DO NOTHING'
        );
        $stmt->execute([
            'user' => $userId,
            'target_month' => $target,
            'source_user' => $userId,
            'previous_month' => $previous,
            'target_user' => $userId,
            'target_month_check' => $target,
        ]);
        $count = $stmt->rowCount();
        Auth::auditLog($userId, 'budget.copied_previous', 'budget', null, ['from' => $previous, 'to' => $target, 'count' => $count]);
        return $count;
    }
}
