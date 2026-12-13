<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Core\Response;
use App\Models\SavingModel;

/** Tool MCP untuk tabungan terkunci. */
final class SavingTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listSavings(int $userId, array $args, array $config): array
    {
        $model = new SavingModel();
        return ['savings' => $model->listByUser($userId), 'allocations' => $model->listAllocationsByUser($userId)];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function createSaving(int $userId, array $args, array $config): array
    {
        $id = (new SavingModel())->create($userId, $args);
        return ['id' => $id, 'message' => 'Target tabungan dibuat.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function contributeSaving(int $userId, array $args, array $config): array
    {
        $this->requireGoalAndAccount($args);
        (new SavingModel())->contribute($userId, (int)$args['id'], (int)$args['account_id'], $args['amount'] ?? null);
        return ['message' => 'Setoran tabungan berhasil dipindahkan dari saldo rekening.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function withdrawSaving(int $userId, array $args, array $config): array
    {
        $this->requireGoalAndAccount($args);
        (new SavingModel())->withdraw($userId, (int)$args['id'], (int)$args['account_id'], $args['amount'] ?? null);
        return ['message' => 'Dana tabungan berhasil dicairkan ke rekening pilihan.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function purchaseSaving(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id (tabungan) wajib diisi.');
        }
        $res = (new SavingModel())->purchase($userId, (int)$args['id']);
        return ['message' => 'Target tabungan berhasil dibeli.'] + $res;
    }

    /** @param array<string, mixed> $args */
    private function requireGoalAndAccount(array $args): void
    {
        if (empty($args['id']) || empty($args['account_id'])) {
            Response::fail('Parameter id (tabungan) dan account_id wajib diisi.');
        }
    }
}
