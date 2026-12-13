<?php
declare(strict_types=1);

/**
 * Bootstrap inti aplikasi CashFlash (Arsitektur MVC PHP Native + PostgreSQL).
 * Fungsi: Memuat konfigurasi, mendaftarkan autoloader PSR-4 App\*,
 * menginisialisasi sesi & koneksi DB, serta memuat helper global dari Core/Helpers.php.
 */

use App\Core\Auth;
use App\Core\Database;

$config = require dirname(__DIR__) . '/config/app.php';

// Di shared hosting, php.ini bisa mengaktifkan display_errors secara default.
// Pastikan produksi tidak membocorkan stack trace ke pengunjung.
ini_set('display_errors', !empty($config['debug']) ? '1' : '0');
error_reporting(!empty($config['debug']) ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_NOTICE));

// Autoloader PSR-4 terpusat untuk seluruh kelas App\* (Core, Controllers, Models, Services)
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
Auth::startSession($config);

// Helper kompatibilitas global tetap tersedia untuk seluruh entry point.
require_once __DIR__ . '/Core/Helpers.php';
