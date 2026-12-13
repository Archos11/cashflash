<?php
declare(strict_types=1);

/**
 * Bootstrap khusus endpoint MCP.
 * Fungsi: memuat config, autoloader PSR-4, dan DB tanpa memulai session cookie.
 * Alasan: endpoint MCP diautentikasi dengan Bearer token, bukan cookie,
 * sehingga tidak boleh terkena CSRF/session state aplikasi web.
 */

use App\Core\Database;

$config = require dirname(__DIR__) . '/config/app.php';

ini_set('display_errors', !empty($config['debug']) ? '1' : '0');
error_reporting(!empty($config['debug']) ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_NOTICE));

spl_autoload_register(function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, 4));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

Database::configure($config);
require_once __DIR__ . '/Core/Helpers.php';
