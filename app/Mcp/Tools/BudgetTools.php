<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Core\Response;
use App\Models\BudgetModel;

/** Tool MCP untuk anggaran bulanan. */
final class BudgetTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listBudgets(int $userId, array $args, array $config): array
    {
        $model = new BudgetModel();
        return ['budgets' => $model->listRecentByUser($userId), 'spending' => $model->listSpendByUser($userId)];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function setBudget(int $userId, array $args, array $config): array
    {
        $id = (new BudgetModel())->save($userId, $args);
        return ['id' => $id, 'message' => 'Anggaran berhasil disimpan.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function copyBudgetPreviousMonth(int $userId, array $args, array $config): array
    {
        if (empty($args['month'])) {
            Response::fail('Parameter month (YYYY-MM-DD) wajib diisi.');
        }
        $copied = (new BudgetModel())->copyPreviousMonth($userId, (string)$args['month']);
        return ['copied' => $copied, 'message' => $copied . ' kategori anggaran disalin dari bulan sebelumnya.'];
    }
}
