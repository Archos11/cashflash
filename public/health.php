<?php
declare(strict_types=1);

/**
 * Health check ringan untuk load balancer / PaaS / Docker.
 * Sengaja tidak memuat bootstrap agar tetap merespons walau DB sedang gangguan.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

http_response_code(200);
echo json_encode([
    'ok' => true,
    'app' => getenv('APP_NAME') ?: 'CashFlash',
    'time' => gmdate('c'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
