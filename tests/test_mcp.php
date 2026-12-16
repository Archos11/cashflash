<?php
declare(strict_types=1);

/**
 * Self-check logika MCP tanpa koneksi database/jaringan.
 * Menjalankan: php tests/test_mcp.php
 */

$root = dirname(__DIR__);
require $root . '/app/bootstrap-mcp.php';

use App\Core\Response;
use App\Mcp\Auth\OAuthServer;
use App\Mcp\Auth\TokenService;
use App\Mcp\JsonRpc;
use App\Mcp\Http\SessionStore;
use App\Mcp\McpToolFailure;
use App\Mcp\ToolRegistry;

$failures = [];
$checks = 0;
$check = static function (bool $condition, string $label) use (&$failures, &$checks): void {
    $checks++;
    if ($condition) {
        echo "OK: {$label}\n";
    } else {
        $failures[] = $label;
        echo "FAIL: {$label}\n";
    }
};

// 1. PKCE S256 sesuai vektor RFC 7636
$verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
$check(TokenService::pkceChallenge($verifier) === 'E9Melhoa2OwvFrEMTJguCHaoeK1t8URWbuGJSstw-cM',
    'PKCE S256 menghasilkan challenge RFC 7636');

// 2. Format & hashing token
$token = TokenService::newToken();
$check(str_starts_with($token, 'cfl_') && strlen($token) >= 40, 'PAT diawali cfl_ dan cukup panjang');
$check(TokenService::isPat($token) && TokenService::isPat('kfl_' . str_repeat('a', 43)),
    'TokenGuard mengenali prefix baru cfl_ dan prefix lama kfl_');
$check(TokenService::PREFIX_OAUTH_ACCESS === 'cflo_' && TokenService::PREFIX_OAUTH_REFRESH === 'cflr_'
    && TokenService::PREFIX_OAUTH_CLIENT === 'cflc_' && TokenService::PREFIX_OAUTH_SECRET === 'cfls_',
    'Prefix OAuth memakai namespace CashFlash cf*');
$check(strlen(TokenService::hash($token)) === 64 && TokenService::hash($token) !== $token,
    'Token disimpan sebagai SHA-256, bukan plaintext');

// 3. Redirect URI & scope
$check(TokenService::validRedirectUri('https://claude.ai/api/mcp/auth_callback'), 'Redirect HTTPS diterima');
$check(TokenService::validRedirectUri('http://127.0.0.1:3000/callback'), 'Redirect loopback HTTP diterima');
$check(!TokenService::validRedirectUri('http://example.com/callback'), 'Redirect HTTP non-loopback ditolak');
$check(!TokenService::validRedirectUri('https://example.com/cb#frag'), 'Redirect dengan fragment ditolak');
$check(TokenService::filterScopes(['finance:read', 'admin'], ['finance:read', 'finance:write']) === ['finance:read'],
    'Scope filtering membuang scope tidak dikenal');

// 3b. Audience binding: alias /mcp.php == kanonik /mcp
$check(TokenService::normalizeResource('https://domain/mcp.php/') === 'https://domain/mcp'
    && TokenService::normalizeResource('https://domain/mcp') === 'https://domain/mcp'
    && TokenService::normalizeResource('https://domain/mcp-tokens') === 'https://domain/mcp-tokens',
    'Audience /mcp.php dinormalkan ke /mcp tanpa mengubah path lain');

// 4. Daftar tool lengkap & konsisten
$registry = new ToolRegistry();
$tools = $registry->all();
$names = array_column($tools, 'name');
$check(count($names) === count(array_unique($names)), 'Nama tool unik');
foreach (['list_accounts', 'create_transaction', 'update_transaction', 'delete_transaction',
          'list_budgets', 'contribute_saving', 'record_debt_payment', 'record_investment_trade',
          'get_financial_summary', 'list_categories'] as $required) {
    $check(in_array($required, $names, true), 'Tool terdaftar: ' . $required);
}
$schemaOk = true;
$scopeOk = true;
foreach ($tools as $tool) {
    $schemaOk = $schemaOk && ($tool['inputSchema']['type'] ?? '') === 'object'
        && isset($tool['inputSchema']['properties']['dry_run'])
        && is_array($tool['handler']);
    $scopeOk = $scopeOk && in_array($tool['scope'], ['finance:read', 'finance:write'], true);
}
$check($schemaOk, 'Semua tool punya JSON Schema & opsi dry_run');
$check($scopeOk, 'Semua tool punya scope valid');
$public = $registry->publicList(['scopes' => ['finance:read']]);
$check(!isset($public[0]['handler']) && count($public) < count($tools),
    'tools/list tidak membocorkan handler & menyaring tool write');

// 5. Mode tool: validasi model dilempar, bukan exit()
\App\Core\Response::useToolMode(true);
$thrown = false;
try {
    Response::fail('Contoh kegagalan.');
} catch (McpToolFailure $e) {
    $thrown = $e->getMessage() === 'Contoh kegagalan.';
} finally {
    \App\Core\Response::useToolMode(false);
}
$check($thrown, 'Response::fail() menjadi McpToolFailure saat mode tool aktif');

// 6. Metadata OAuth 2.1
$oauth = new OAuthServer($config);
$metadata = $oauth->metadata();
$check(($metadata['code_challenge_methods_supported'] ?? []) === ['S256'], 'AS metadata mengikhlarkan PKCE S256');
$check(!empty($metadata['registration_endpoint']) && !empty($metadata['revocation_endpoint']),
    'AS metadata memuat registration & revocation endpoint');
$resource = $oauth->resourceMetadata();
$check(!empty($resource['authorization_servers']) && !empty($resource['resource']), 'PRM memuat resource & issuer');

// 7. Endpoint menolak request tanpa Bearer sebelum menyentuh DB
$rpc = new JsonRpc($config, new \App\Mcp\Auth\TokenGuard($config), $registry, new SessionStore());
$result = $rpc->handle([
    'REQUEST_METHOD' => 'POST',
    'HTTP_ACCEPT' => 'application/json, text/event-stream',
], '{"jsonrpc":"2.0","id":1,"method":"tools/list"}');
$check($result['status'] === 401 && str_contains((string)($result['headers']['WWW-Authenticate'] ?? ''), 'resource_metadata'),
    'Request tanpa token ditolak 401 dengan OAuth challenge');

// 8. Migrasi idempoten
$migration = (string)file_get_contents($root . '/database/migrations/001_mcp.sql');
$check(str_contains($migration, 'CREATE TABLE IF NOT EXISTS mcp_personal_tokens')
    && str_contains($migration, 'CREATE TABLE IF NOT EXISTS mcp_oauth_tokens'),
    'Migrasi MCP bersifat idempoten');

echo "\n";
if ($failures !== []) {
    echo 'GAGAL: ' . count($failures) . ' dari ' . $checks . ' pemeriksaan.' . PHP_EOL;
    exit(1);
}
echo "OK: Semua {$checks} pemeriksaan MCP lulus.\n";
