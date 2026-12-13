<?php
declare(strict_types=1);

/**
 * Konfigurasi utama aplikasi CashFlash.
 * Fungsi: Membaca variabel environment dari file .env dan menyediakan array konfigurasi sistem.
 * Terhubung dengan: .env (sumber variabel), app/bootstrap.php (pengonsumsi konfigurasi).
 */

/**
 * Muat file .env baris demi baris ke environment runtime tanpa library luar.
 */
if (!function_exists('load_env_file')) {
    function load_env_file(string $path): void
    {
        if (!is_file($path)) return;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if ($value !== '' && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
                $value = substr($value, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) putenv($key . '=' . $value);
        }
    }
}

// Muat berkas .env dari direktori root proyek
load_env_file(dirname(__DIR__) . '/.env');

// Setel zona waktu aplikasi
date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Jakarta');

$databaseUrl = trim((string)(getenv('DATABASE_URL') ?: ''));
$parsedDb = $databaseUrl !== '' ? parse_url($databaseUrl) : false;
$parsedDbQuery = [];
if (is_array($parsedDb) && !empty($parsedDb['query'])) {
    parse_str($parsedDb['query'], $parsedDbQuery);
}

// Kembalikan konfigurasi terpusat
return [
    'name' => getenv('APP_NAME') ?: 'CashFlash',
    'env' => getenv('APP_ENV') ?: 'production',
    // Debug hanya boleh aktif di luar production, terlepas dari nilai APP_DEBUG.
    'debug' => filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOLEAN)
        && strtolower((string)(getenv('APP_ENV') ?: 'production')) !== 'production',
    'url' => rtrim(getenv('APP_URL') ?: '', '/'),
    'session_name' => getenv('SESSION_NAME') ?: 'cashflash_session',
    'session_lifetime' => max(600, (int)(getenv('SESSION_LIFETIME') ?: 7200)),
    'db' => [
        'host' => getenv('DB_HOST') ?: (is_array($parsedDb) && !empty($parsedDb['host']) ? $parsedDb['host'] : '127.0.0.1'),
        'port' => getenv('DB_PORT') ?: (is_array($parsedDb) && !empty($parsedDb['port']) ? (string)$parsedDb['port'] : '5432'),
        'name' => getenv('DB_NAME') ?: (is_array($parsedDb) && !empty($parsedDb['path']) ? ltrim($parsedDb['path'], '/') : 'cashflash'),
        'user' => getenv('DB_USER') ?: (is_array($parsedDb) && isset($parsedDb['user']) ? rawurldecode($parsedDb['user']) : 'postgres'),
        'password' => getenv('DB_PASSWORD') !== false ? (string)getenv('DB_PASSWORD') : (is_array($parsedDb) && isset($parsedDb['pass']) ? rawurldecode($parsedDb['pass']) : ''),
        'sslmode' => getenv('DB_SSLMODE') ?: (string)($parsedDbQuery['sslmode'] ?? 'prefer'),
        'sslrootcert' => getenv('DB_SSLROOTCERT') ?: (string)($parsedDbQuery['sslrootcert'] ?? ''),
    ],
    'gemini' => [
        'key' => getenv('GEMINI_API_KEY') ?: '',
        'model' => getenv('GEMINI_MODEL') ?: 'gemini-3.1-flash-lite',
    ],
    'coingecko' => [
        'key' => getenv('COINGECKO_API_KEY') ?: '',
        'base_url' => rtrim(getenv('COINGECKO_BASE_URL') ?: 'https://api.coingecko.com/api/v3', '/'),
    ],
    'yahoo_finance' => [
        'base_url' => rtrim(getenv('YAHOO_SAHAM_BASE_URL') ?: 'https://query1.finance.yahoo.com/v8/finance/chart', '/'),
        'search_url' => rtrim(getenv('YAHOO_SEARCH_URL') ?: 'https://query1.finance.yahoo.com/v1/finance/search', '/'),
        'rss_url' => rtrim(getenv('YAHOO_NEWS_RSS_URL') ?: 'https://feeds.finance.yahoo.com/rss/2.0/headline', '/'),
        'cache_seconds' => max(60, (int)(getenv('YAHOO_SAHAM_CACHE_SECONDS') ?: 300)),
        'news_cache_seconds' => max(60, (int)(getenv('YAHOO_NEWS_CACHE_SECONDS') ?: 300)),
        'timeout' => max(3, (int)(getenv('YAHOO_SAHAM_TIMEOUT') ?: 10)),
    ],
    'fx' => [
        'usd_idr' => max(1.0, (float)(getenv('USD_IDR_RATE') ?: 16000)),
    ],
    'upload_max_bytes' => (int)(getenv('UPLOAD_MAX_BYTES') ?: 5242880),
    'smtp' => [
        'host' => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
        'port' => (int)(getenv('SMTP_PORT') ?: 465),
        'user' => getenv('SMTP_USER') ?: '',
        'pass' => getenv('SMTP_PASS') ?: '',
        'from_name' => getenv('SMTP_FROM_NAME') ?: 'CashFlash',
    ],
    'mcp' => [
        'enabled' => filter_var(getenv('MCP_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'base_url' => rtrim(
            getenv('MCP_BASE_URL') ?: (rtrim(getenv('APP_URL') ?: '', '/') . '/mcp.php'),
            '/'
        ),
        'issuer' => rtrim(getenv('MCP_ISSUER_URL') ?: (getenv('APP_URL') ?: ''), '/'),
        'name' => (getenv('APP_NAME') ?: 'CashFlash') . ' MCP',
        'version' => '1.0.0',
        'access_ttl' => max(60, (int)(getenv('MCP_ACCESS_TOKEN_TTL') ?: 3600)),
        'refresh_ttl' => max(3600, (int)(getenv('MCP_REFRESH_TOKEN_TTL') ?: 2592000)),
        'code_ttl' => 600,
        'dcr_enabled' => filter_var(getenv('MCP_DCR_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'cimd_enabled' => filter_var(getenv('MCP_CIMD_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'pat_enabled' => filter_var(getenv('MCP_PAT_ENABLED') ?: 'true', FILTER_VALIDATE_BOOLEAN),
        'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string)(getenv('MCP_ALLOWED_ORIGINS') ?: ''))))),
        'max_body_bytes' => 1048576,
        'scopes' => ['finance:read', 'finance:write'],
    ],
];
