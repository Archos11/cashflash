<?php
declare(strict_types=1);

/**
 * Smoke test HTTP untuk endpoint MCP yang sudah berjalan.
 *
 *   MCP_TEST_URL=https://domain/mcp.php MCP_TEST_TOKEN=cfl_xxx php tests/mcp_smoke.php
 *
 * Membutuhkan ekstensi cURL dan koneksi ke server dengan tabel MCP ter-migrasi.
 */

$url = getenv('MCP_TEST_URL') ?: 'http://127.0.0.1:8000/mcp.php';
$token = getenv('MCP_TEST_TOKEN') ?: '';
if ($token === '') {
    fwrite(STDERR, "Set MCP_TEST_TOKEN dengan Personal Access Token terlebih dahulu.\n");
    exit(1);
}
if (!function_exists('curl_init')) {
    fwrite(STDERR, "Ekstensi cURL diperlukan.\n");
    exit(1);
}

/** @return array{status: int, headers: array<string, string>, body: array} */
function rpc(string $url, string $token, array $payload, array $extraHeaders = []): array
{
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json, text/event-stream',
                'Authorization: Bearer ' . $token];
    foreach ($extraHeaders as $h) {
        $headers[] = $h;
    }
    $captured = [];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$captured): int {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $captured[strtolower(trim($name))] = trim($value);
            }
            return strlen($line);
        },
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    return ['status' => $status, 'headers' => $captured, 'body' => is_array($decoded) ? $decoded : []];
}

$failures = [];
$check = static function (bool $condition, string $label) use (&$failures): void {
    echo ($condition ? 'OK: ' : 'FAIL: ') . $label . "\n";
    if (!$condition) {
        $failures[] = $label;
    }
};

echo "MCP smoke test: {$url}\n";

$init = rpc($url, $token, [
    'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
    'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => [],
                 'clientInfo' => ['name' => 'cashflash-smoke', 'version' => '1.0']],
]);
$session = (string)($init['headers']['mcp-session-id'] ?? '');
$check($init['status'] === 200 && $session !== '', 'initialize mengembalikan Mcp-Session-Id');
$check(($init['body']['result']['protocolVersion'] ?? '') === '2025-11-25', 'Versi protokol dinegosiasi');

$notify = rpc($url, $token, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'],
    ['Mcp-Session-Id: ' . $session]);
$check($notify['status'] === 202, 'notifications/initialized diterima (202)');

$list = rpc($url, $token, ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'],
    ['Mcp-Session-Id: ' . $session, 'MCP-Protocol-Version: 2025-11-25']);
$tools = array_column($list['body']['result']['tools'] ?? [], 'name');
$check($list['status'] === 200 && in_array('create_transaction', $tools, true), 'tools/list memuat create_transaction');

$call = rpc($url, $token, [
    'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
    'params' => ['name' => 'get_financial_summary', 'arguments' => []],
], ['Mcp-Session-Id: ' . $session, 'MCP-Protocol-Version: 2025-11-25']);
$check(($call['body']['result']['isError'] ?? true) === false, 'tools/call get_financial_summary berhasil');

$discover = rpc($url, $token, [
    'jsonrpc' => '2.0', 'id' => 4, 'method' => 'server/discover',
    'params' => ['_meta' => [
        'io.modelcontextprotocol/protocolVersion' => '2026-07-28',
        'io.modelcontextprotocol/clientCapabilities' => [],
    ]],
], ['MCP-Protocol-Version: 2026-07-28', 'Mcp-Method: server/discover']);
$check(in_array('2026-07-28', $discover['body']['result']['supportedVersions'] ?? [], true),
    'Era stateless 2026-07-28 merespons server/discover');

echo "\n";
if ($failures !== []) {
    echo 'GAGAL: ' . count($failures) . ' pemeriksaan.' . PHP_EOL;
    exit(1);
}
echo "OK: Semua pemeriksaan smoke test lulus.\n";
