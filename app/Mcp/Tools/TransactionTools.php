<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Core\Response;
use App\Models\TransactionModel;

/** Tool MCP untuk pencatatan transaksi kas. */
final class TransactionTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listTransactions(int $userId, array $args, array $config): array
    {
        return (new TransactionModel())->listForMcp($userId, $args);
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function getTransaction(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id wajib diisi.');
        }
        $tx = (new TransactionModel())->findOwned($userId, (int)$args['id']);
        if ($tx === null) {
            Response::fail('Transaksi tidak ditemukan.', 404);
        }
        return ['transaction' => $tx];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function createTransaction(int $userId, array $args, array $config): array
    {
        $args['source'] = 'ai_text';
        $id = (new TransactionModel())->create($userId, $args);
        return ['id' => $id, 'message' => 'Transaksi berhasil disimpan dan saldo diperbarui.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function updateTransaction(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id wajib diisi.');
        }
        $id = (int)$args['id'];
        $model = new TransactionModel();
        $existing = $model->findOwned($userId, $id);
        if ($existing === null) {
            Response::fail('Transaksi tidak ditemukan.', 404);
        }
        // Tool menerima patch; lengkapi field wajib dari data lama.
        $args = array_merge([
            'type' => $existing['type'],
            'amount' => $existing['amount'],
            'account_id' => $existing['account_id'],
            'destination_account_id' => $existing['destination_account_id'],
            'occurred_at' => $existing['occurred_at'],
            'category' => $existing['category'],
            'description' => $existing['description'] ?? '',
        ], $args);
        $model->update($userId, $id, $args);
        return ['id' => $id, 'message' => 'Transaksi diperbarui dan saldo dikalkulasi ulang.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function deleteTransaction(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id wajib diisi.');
        }
        $id = (int)$args['id'];
        (new TransactionModel())->softDelete($userId, $id);
        return ['id' => $id, 'message' => 'Transaksi dibatalkan dan saldo disesuaikan.'];
    }
}
