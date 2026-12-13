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

        $sslMode = (string)($d['sslmode'] ?? 'prefer');
        $sslRootCert = trim((string)($d['sslrootcert'] ?? ''));
        if ($sslRootCert === '' && in_array($sslMode, ['verify-ca', 'verify-full'], true)) {
            // Pada Windows/XAMPP libpq tidak selalu memiliki root.crt bawaan; gunakan CA bundle PHP/sistem jika tersedia.
            foreach ([
                (string)ini_get('openssl.cafile'),
                (string)ini_get('curl.cainfo'),
                '/etc/ssl/certs/ca-certificates.crt',
                '/etc/pki/tls/certs/ca-bundle.crt',
            ] as $candidate) {
                if ($candidate !== '' && is_file($candidate)) {
                    $sslRootCert = $candidate;
                    break;
                }
            }
            // libpq otherwise falls back to ~/.postgresql/root.crt, which is absent on many PaaS runtimes.
            if ($sslRootCert === '' && $sslMode === 'verify-full') {
                $sslRootCert = 'system';
            }
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s;connect_timeout=10',
            $d['host'] ?? '127.0.0.1',
            $d['port'] ?? '5432',
            $d['name'] ?? 'cashflash',
            $sslMode
        );
        if ($sslRootCert !== '') {
            $dsn .= ';sslrootcert=' . str_replace('\\', '/', $sslRootCert);
        }

        self::$pdo = new PDO($dsn, (string)($d['user'] ?? 'postgres'), (string)($d['password'] ?? ''), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // menjaga transaksi tetap atomik di semua hosting.
            PDO::ATTR_EMULATE_PREPARES => true,
        ]);

        return self::$pdo;
    }
}
