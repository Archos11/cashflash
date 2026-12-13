<?php
declare(strict_types=1);

/**
 * Entry point untuk shared hosting yang document root-nya adalah folder proyek.
 * Mengalihkan pengunjung ke folder public/ dengan URL ABSOLUT agar tetap benar
 * baik di domain root, subfolder, HTTP, maupun HTTPS / reverse proxy.
 */

$https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https')
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on')
    || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

$host = (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost');
// Tolak karakter berbahaya pada Host header (pencegahan header injection).
if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
    $host = 'localhost';
}

$script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
$base = rtrim((string)preg_replace('#/?index\.php$#i', '', $script), '/');

header('Location: ' . ($https ? 'https' : 'http') . '://' . $host . $base . '/public/', true, 302);
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
exit;
