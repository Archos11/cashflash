<?php
declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

/**
 * Pengelola koneksi tunggal PDO PostgreSQL aplikasi.
 */
final class Database
{
    private static ?PDO $pdo = null;
    private static array $dbConfig = [];

    public static function configure(array $config): void
    {
        self::$dbConfig = $config['db'] ?? [];
    }

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        if (!extension_loaded('pdo_pgsql')) {
            throw new RuntimeException('Ekstensi PHP pdo_pgsql belum aktif. Aktifkan extension=pdo_pgsql lalu restart PHP.');
        }

        $d = self::$dbConfig;
        if (empty($d) && isset($GLOBALS['config']['db'])) {
            $d = $GLOBALS['config']['db'];
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;connect_timeout=10',
            $d['host'] ?? '127.0.0.1',
            $d['port'] ?? '5432',
            $d['name'] ?? 'cashflash',
            $d['sslmode'] ?? 'prefer'
        );

        self::$pdo = new PDO($dsn, (string)($d['user'] ?? 'postgres'), (string)($d['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // menjaga transaksi tetap atomik di semua hosting.
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);

        return self::$pdo;
    }
}
