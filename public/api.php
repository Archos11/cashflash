<?php
declare(strict_types=1);

/**
 * Front Controller API Pusat CashFlash (Arsitektur MVC PHP Native + PostgreSQL).
 */

use App\Controllers\AccountController;
use App\Controllers\AdminController;
use App\Controllers\AiController;
use App\Controllers\AppController;
use App\Controllers\AuthController;
use App\Controllers\BudgetController;
use App\Controllers\DebtController;
use App\Controllers\InvestmentController;
use App\Controllers\McpTokenController;
use App\Controllers\MonitorController;
use App\Controllers\NewsController;
use App\Controllers\SavingController;
use App\Controllers\TransactionController;
use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

require dirname(__DIR__) . '/app/bootstrap.php';

$request = new Request();
$action = $request->action();

if ($request->method() !== 'GET') {
    Auth::requireCsrf();
}

$router = new Router();
$router->registerMap([
    'app.bootstrap'            => [AppController::class, 'bootstrap'],

    // Autentikasi & Profil
    'auth.csrf'                => [AuthController::class, 'csrf'],
    'auth.me'                  => [AuthController::class, 'me'],
    'auth.register'            => [AuthController::class, 'register'],
    'auth.login'               => [AuthController::class, 'login'],
    'auth.logout'              => [AuthController::class, 'logout'],
    'profile.update'           => [AuthController::class, 'updateProfile'],
    'auth.forgot_password'     => [AuthController::class, 'forgotPassword'],
    'auth.reset_password'      => [AuthController::class, 'resetPassword'],

    // Akun & Kas
    'accounts.save'            => [AccountController::class, 'save'],
    'accounts.archive'         => [AccountController::class, 'archive'],

    // Transaksi
    'transactions.create'      => [TransactionController::class, 'create'],
    'transactions.update'      => [TransactionController::class, 'update'],
    'transactions.delete'      => [TransactionController::class, 'delete'],

    // Anggaran
    'budgets.save'             => [BudgetController::class, 'save'],
    'budgets.copy_previous'    => [BudgetController::class, 'copyPrevious'],

    // Tabungan
    'savings.save'             => [SavingController::class, 'save'],
    'savings.contribute'       => [SavingController::class, 'contribute'],
    'savings.withdraw'         => [SavingController::class, 'withdraw'],
    'savings.purchase'         => [SavingController::class, 'purchase'],

    // Hutang & Piutang
    'debts.save'               => [DebtController::class, 'save'],
    'debts.payment'            => [DebtController::class, 'payment'],

    // MCP — Personal Access Token (memakai session + CSRF aplikasi)
    'mcp.tokens.list'          => [McpTokenController::class, 'list'],
    'mcp.tokens.create'        => [McpTokenController::class, 'create'],
    'mcp.tokens.revoke'        => [McpTokenController::class, 'revoke'],

    // Asisten AI Gemini
    'ai.parse'                 => [AiController::class, 'parse'],
    'ai.confirm'               => [AiController::class, 'confirm'],
    'ai.cancel'                => [AiController::class, 'cancel'],

    // Investasi Kripto, Saham BEI & Berita Pasar Yahoo Finance
    'crypto.prices'            => [InvestmentController::class, 'cryptoPrices'],
    'investments.trade'        => [InvestmentController::class, 'trade'],
    'market.stocks'            => [InvestmentController::class, 'stocks'],
    'market.stock.quotes'      => [InvestmentController::class, 'stockQuotes'],
    'market.stock.quote'       => [InvestmentController::class, 'stockQuote'],
    'market.news'              => [NewsController::class, 'index'],
    'crypto.wallet.save'       => [InvestmentController::class, 'saveWallet'],
    'crypto.holding.save'      => [InvestmentController::class, 'saveCryptoHolding'],
    'crypto.trade'             => [InvestmentController::class, 'cryptoTrade'],

    // Pemantau & Laporan
    'monitor.disconnect'       => [MonitorController::class, 'disconnect'],
    'monitor.code'             => [MonitorController::class, 'code'],
    'monitor.code.regenerate'  => [MonitorController::class, 'regenerateCode'],
    'monitor.reports.mine'     => [MonitorController::class, 'myReports'],
    'monitor.connect'          => [MonitorController::class, 'connect'],
    'monitor.overview'         => [MonitorController::class, 'overview'],
    'reports.create'           => [MonitorController::class, 'createReport'],
    'reports.evidence'         => [MonitorController::class, 'uploadEvidence'],
    'reports.mine'             => [MonitorController::class, 'ownerReports'],

    // Administrator
    'admin.data'               => [AdminController::class, 'data'],
    'admin.link_revoke'        => [AdminController::class, 'revokeLink'],
    'admin.suspend'            => [AdminController::class, 'suspend'],
    'admin.report_audit'       => [AdminController::class, 'auditReport'],
    'reports.evidence_download'=> [AdminController::class, 'downloadEvidence'],
]);

try {
    $router->dispatch($action, $request, $config);
} catch (Throwable $e) {
    // PHP stack trace includes method arguments, which can contain passwords.
    error_log(sprintf('API uncaught at %s:%d: %s', $e->getFile(), $e->getLine(), $e->getMessage()));
    if ($e instanceof InvalidArgumentException) {
        Response::fail(!empty($config['debug']) ? $e->getMessage() : 'Permintaan tidak valid.', 422);
    }
    if (!empty($config['debug'])) {
        Response::json(['ok' => false, 'message' => $e->getMessage()], 500);
    }
    Response::json(['ok' => false, 'message' => 'Terjadi kesalahan pada server. Coba beberapa saat lagi.'], 500);
}
