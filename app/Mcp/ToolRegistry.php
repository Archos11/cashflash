<?php
declare(strict_types=1);

namespace App\Mcp;

use App\Mcp\Auth\TokenService;
use App\Mcp\Tools\AccountTools;
use App\Mcp\Tools\BudgetTools;
use App\Mcp\Tools\DebtTools;
use App\Mcp\Tools\InvestmentTools;
use App\Mcp\Tools\SavingTools;
use App\Mcp\Tools\SummaryTools;
use App\Mcp\Tools\TransactionTools;

/**
 * Daftar tool yang diekspos ke klien MCP beserta JSON Schema input-nya.
 * Satu definisi dipakai bersama oleh era protokol handshake dan stateless.
 */
final class ToolRegistry
{
    /** @return array<int, array<string, mixed>> */
    public function all(): array
    {
        $def = function (
            string $name,
            string $description,
            string $scope,
            string $class,
            string $method,
            array $properties = [],
            array $required = []
        ): array {
            $properties['dry_run'] = [
                'type' => 'boolean',
                'description' => 'If true, return the supplied arguments without executing the operation. This is not a validation result. Default false (writes are applied).',
            ];
            return [
                'name' => $name,
                'description' => $description,
                'scope' => $scope,
                'handler' => [$class, $method],
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => $properties,
                    'required' => array_values($required),
                    'additionalProperties' => false,
                ],
            ];
        };

        $read = TokenService::SCOPE_READ;
        $write = TokenService::SCOPE_WRITE;
        $accountId = ['type' => 'integer', 'minimum' => 1, 'description' => 'Own account ID; call list_accounts first.'];
        $amount = ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Amount in IDR (Rupiah).'];
        $id = ['type' => 'integer', 'minimum' => 1, 'description' => 'Record ID returned by a list or create tool.'];
        $date = ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'Date YYYY-MM-DD.'];

        return [
            $def('list_accounts', 'List active cash/bank accounts with balances. Use this to find account_id for other tools.', $read, AccountTools::class, 'listAccounts'),
            $def('create_account', 'Create a new cash, bank, e-wallet or other account. Initial balance creates an opening transaction.', $write, AccountTools::class, 'createAccount', [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100, 'description' => 'Account name. Must be unique for this user (e.g. Tunai, Rekening Bank, BCA Utama).'],
                'account_type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'ewallet', 'other'], 'default' => 'cash'],
                'balance' => ['type' => 'number', 'minimum' => 0, 'description' => 'Initial balance in IDR.'],
                'account_number' => ['type' => 'string', 'maxLength' => 80],
            ], ['name']),
            $def('update_account', 'Rename or change the type/number of an existing account.', $write, AccountTools::class, 'updateAccount', [
                'id' => $id,
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'account_type' => ['type' => 'string', 'enum' => ['cash', 'bank', 'ewallet', 'other']],
                'account_number' => ['type' => 'string', 'maxLength' => 80],
            ], ['id']),
            $def('archive_account', 'Archive an account. Fails if it still has active transactions.', $write, AccountTools::class, 'archiveAccount', ['id' => $id], ['id']),

            $def('list_transactions', 'List transactions with optional date, account, type and category filters. Returns newest first with pagination.', $read, TransactionTools::class, 'listTransactions', [
                'date_from' => $date,
                'date_to' => $date,
                'account_id' => $accountId,
                'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'transfer', 'opening', 'lock', 'unlock']],
                'category' => ['type' => 'string', 'maxLength' => 100],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
            ]),
            $def('get_transaction', 'Get one transaction by ID.', $read, TransactionTools::class, 'getTransaction', ['id' => $id], ['id']),
            $def('create_transaction', 'Record an income, expense or transfer and update the account balance immediately.', $write, TransactionTools::class, 'createTransaction', [
                'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'transfer'], 'description' => 'income adds money, expense spends it, transfer moves it between own accounts.'],
                'amount' => $amount,
                'account_id' => $accountId,
                'destination_account_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Required only for transfers; must differ from account_id.'],
                'occurred_at' => $date,
                'category' => ['type' => 'string', 'maxLength' => 100, 'description' => 'e.g. Makanan, Transportasi, Gaji. Normalized by the app.'],
                'description' => ['type' => 'string', 'maxLength' => 2000],
            ], ['type', 'amount', 'account_id']),
            $def('update_transaction', 'Edit an existing income/expense/transfer and recalculate balances. Send only the fields to change plus id.', $write, TransactionTools::class, 'updateTransaction', [
                'id' => $id,
                'type' => ['type' => 'string', 'enum' => ['income', 'expense', 'transfer']],
                'amount' => $amount,
                'account_id' => $accountId,
                'destination_account_id' => ['type' => 'integer', 'minimum' => 1],
                'occurred_at' => $date,
                'category' => ['type' => 'string', 'maxLength' => 100],
                'description' => ['type' => 'string', 'maxLength' => 2000],
            ], ['id']),
            $def('delete_transaction', 'Cancel a transaction (soft delete) and reverse its balance effect.', $write, TransactionTools::class, 'deleteTransaction', ['id' => $id], ['id']),

            $def('list_budgets', 'List monthly budgets and spending per category.', $read, BudgetTools::class, 'listBudgets'),
            $def('set_budget', 'Set or replace the monthly spending limit for a category.', $write, BudgetTools::class, 'setBudget', [
                'category' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'limit_amount' => ['type' => 'number', 'minimum' => 0, 'description' => 'Monthly limit in IDR.'],
                'month' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'Any date in the target month; defaults to current month.'],
            ], ['category', 'limit_amount']),
            $def('copy_budget_previous_month', 'Copy budget categories from the previous month into the given month.', $write, BudgetTools::class, 'copyBudgetPreviousMonth', ['month' => $date], ['month']),

            $def('list_savings', 'List savings goals and their per-account locked allocations.', $read, SavingTools::class, 'listSavings'),
            $def('create_saving', 'Create a savings goal.', $write, SavingTools::class, 'createSaving', [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                'target_amount' => $amount,
                'target_date' => $date,
                'notes' => ['type' => 'string'],
            ], ['name', 'target_amount']),
            $def('contribute_saving', 'Move money from an account balance into a savings goal.', $write, SavingTools::class, 'contributeSaving', [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Savings goal ID.'],
                'account_id' => $accountId,
                'amount' => $amount,
            ], ['id', 'account_id', 'amount']),
            $def('withdraw_saving', 'Withdraw money from a savings goal into a chosen account balance.', $write, SavingTools::class, 'withdrawSaving', [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Savings goal ID.'],
                'account_id' => $accountId,
                'amount' => $amount,
            ], ['id', 'account_id', 'amount']),
            $def('purchase_saving', 'Purchase a completed savings goal using its target amount, keeping any excess in savings.', $write, SavingTools::class, 'purchaseSaving', [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Savings goal ID.'],
            ], ['id']),

            $def('list_debts', 'List payables and receivables with remaining amounts and status.', $read, DebtTools::class, 'listDebts'),
            $def('create_debt', 'Record a payable (hutang) or receivable (piutang).', $write, DebtTools::class, 'createDebt', [
                'debt_type' => ['type' => 'string', 'enum' => ['payable', 'receivable'], 'default' => 'payable'],
                'person_name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                'description' => ['type' => 'string', 'maxLength' => 2000],
                'total_amount' => $amount,
                'due_date' => $date,
            ], ['person_name', 'total_amount']),
            $def('record_debt_payment', 'Record a payment toward a payable or receipt toward a receivable; also creates a cash transaction.', $write, DebtTools::class, 'recordDebtPayment', [
                'id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Debt ID.'],
                'account_id' => $accountId,
                'amount' => $amount,
            ], ['id', 'account_id', 'amount']),

            $def('list_investments', 'List crypto/stock holdings and trade history.', $read, InvestmentTools::class, 'listInvestments'),
            $def('record_investment_trade', 'Record a crypto or stock buy/sell and update the related cash balance.', $write, InvestmentTools::class, 'recordInvestmentTrade', [
                'asset_type' => ['type' => 'string', 'enum' => ['crypto', 'stock']],
                'side' => ['type' => 'string', 'enum' => ['buy', 'sell']],
                'account_id' => $accountId,
                'symbol' => ['type' => 'string', 'minLength' => 1, 'description' => 'e.g. BTC, BBCA.'],
                'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Crypto units.'],
                'lots' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Stock lots (1 lot = 100 shares).'],
                'price' => ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Price per unit (USD for crypto, IDR for stock).'],
                'fee' => ['type' => 'number', 'minimum' => 0],
                'amount_idr' => ['type' => 'number', 'exclusiveMinimum' => 0, 'description' => 'Ignored/deprecated: the server calculates the cash amount from quantity, price and server FX rate.'],
                'trade_date' => $date,
                'wallet_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Optional crypto wallet ID.'],
                'name' => ['type' => 'string', 'maxLength' => 100],
            ], ['asset_type', 'side', 'account_id', 'symbol']),

            $def('get_financial_summary', 'Get total balance, available balance and current month income/expense in IDR.', $read, SummaryTools::class, 'getFinancialSummary'),
            $def('list_categories', 'List canonical transaction categories, writable transaction types and currency.', $read, SummaryTools::class, 'listCategories'),
        ];
    }

    /** Tool description untuk tools/list (tanpa data internal handler/scope). */
    public function publicList(array $principal = []): array
    {
        $tools = [];
        foreach ($this->all() as $tool) {
            if ($principal !== [] && !in_array($tool['scope'], $principal['scopes'] ?? [], true)) {
                continue;
            }
            $tools[] = [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'],
            ];
        }
        return $tools;
    }

    /**
     * Klien tertentu mengirim nama tool berprefix. Prefix lama `kasflow` dan
     * prefix baru `cashflash` sama-sama dinormalisasi agar konfigurasi MCP yang
     * sudah ada tidak terputus setelah rebranding.
     */
    public static function normalizeName(string $name): string
    {
        $normalized = preg_replace('/^(?:mcp__(?:kasflow|cashflash)__|(?:kasflow|cashflash)[:._-]{1,2})/i', '', trim($name));
        return $normalized === null || $normalized === '' ? trim($name) : $normalized;
    }

    /** @return array<string, mixed>|null */
    public function find(string $name): ?array
    {
        $name = self::normalizeName($name);
        foreach ($this->all() as $tool) {
            if ($tool['name'] === $name) {
                return $tool;
            }
        }
        return null;
    }

    /**
     * @param array<string, mixed> $tool
     * @param array<string, mixed> $args
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    public function invoke(array $tool, int $userId, array $args, array $config): array
    {
        [$class, $method] = $tool['handler'];
        $instance = new $class();
        $result = $instance->{$method}($userId, $args, $config);
        return is_array($result) ? $result : ['result' => $result];
    }
}
