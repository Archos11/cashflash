<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Core\Response;
use App\Models\DebtModel;

/** Tool MCP untuk hutang/piutang. */
final class DebtTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listDebts(int $userId, array $args, array $config): array
    {
        return ['debts' => (new DebtModel())->listByUser($userId)];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function createDebt(int $userId, array $args, array $config): array
    {
        $id = (new DebtModel())->create($userId, $args);
        return ['id' => $id, 'message' => 'Hutang/piutang dicatat.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function recordDebtPayment(int $userId, array $args, array $config): array
    {
        if (empty($args['id']) || empty($args['account_id'])) {
            Response::fail('Parameter id (hutang) dan account_id wajib diisi.');
        }
        (new DebtModel())->recordPayment($userId, (int)$args['id'], (int)$args['account_id'], $args['amount'] ?? null);
        return ['message' => 'Pembayaran berhasil dicatat.'];
    }
}
