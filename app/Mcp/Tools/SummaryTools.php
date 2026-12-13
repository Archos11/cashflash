<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Models\AccountModel;
use App\Models\TransactionModel;

/** Tool MCP untuk ringkasan keuangan & referensi kategori. */
final class SummaryTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function getFinancialSummary(int $userId, array $args, array $config): array
    {
        $accounts = (new AccountModel())->listActiveByUser($userId);
        $totals = (new TransactionModel())->monthlyTotals($userId);
        $available = 0.0;
        foreach ($accounts as $account) {
            $available += (float)$account['balance'] - (float)$account['reserved_balance'];
        }
        return [
            'accounts' => count($accounts),
            'balance' => AccountModel::totalBalance($accounts),
            'available_balance' => $available,
            'income_month' => $totals['income_month'] ?? 0,
            'expense_month' => $totals['expense_month'] ?? 0,
            'currency' => 'IDR',
        ];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listCategories(int $userId, array $args, array $config): array
    {
        return [
            'categories' => ['Makanan', 'Minuman', 'Transportasi', 'Tagihan', 'Investasi', 'Gaji', 'Belanja', 'Lainnya'],
            'transaction_types' => ['income', 'expense', 'transfer'],
            'currency' => 'IDR',
        ];
    }
}
