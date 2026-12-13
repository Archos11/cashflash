<?php
declare(strict_types=1);

namespace App\Models;

/**
 * Model agregasi dataset lengkap dashboard keuangan pengguna.
 */
final class DashboardModel extends BaseModel
{
    public function getUserDataset(int $userId): array
    {
        $aiDrafts = new AiDraftModel();
        $aiDrafts->resetStuckProcessing($userId);

        $accounts = new AccountModel();
        $transactions = new TransactionModel($accounts);
        $budgets = new BudgetModel();
        $savings = new SavingModel($accounts);
        $debts = new DebtModel($accounts);
        $monitor = new MonitorModel();
        $investments = new InvestmentModel($transactions);

        $assetRows = $investments->listAssetsByUser($userId);
        $tradeRows = $investments->listTradesByUser($userId);

        return [
            'accounts' => $accounts->listActiveByUser($userId),
            'transactions' => $transactions->listRecentByUser($userId),
            'budgets' => $budgets->listRecentByUser($userId),
            'budget_spend' => $budgets->listSpendByUser($userId),
            'savings' => $savings->listByUser($userId),
            'savings_allocations' => $savings->listAllocationsByUser($userId),
            'debts' => $debts->listByUser($userId),
            'reports' => $monitor->listReportsForOwner($userId),
            'ai_drafts' => $aiDrafts->listPendingByUser($userId),
            'wallets' => $investments->listWalletsByUser($userId),
            'investment_assets' => $assetRows,
            'investment_trades' => $tradeRows,
            'crypto_assets' => array_values(array_filter($assetRows, static fn(array $a): bool => ($a['asset_type'] ?? '') === 'crypto')),
            'crypto_trades' => array_values(array_filter($tradeRows, static fn(array $t): bool => ($t['asset_type'] ?? '') === 'crypto')),
            'stock_assets' => array_values(array_filter($assetRows, static fn(array $a): bool => ($a['asset_type'] ?? '') === 'stock')),
            'stock_trades' => array_values(array_filter($tradeRows, static fn(array $t): bool => ($t['asset_type'] ?? '') === 'stock')),
        ];
    }
}
