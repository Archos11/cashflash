<?php
declare(strict_types=1);

/**
 * CLI pengelola Personal Access Token MCP.
 *
 *   php bin/mcp-token.php create <email|id> "Label" ["finance:read finance:write"] [hari]
 *   php bin/mcp-token.php list <email|id>
 *   php bin/mcp-token.php revoke <prefix-12-karakter>
 *
 * Prefix token disimpan 12 karakter pertama (termasuk `cfl_`), mis. cfl_ab12cd34.
 */

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Database;
use App\Mcp\Auth\TokenService;

function failCli(string $message): never
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

function resolveUserCli(string $identity): int
{
    $pdo = Database::connection();
    if (ctype_digit($identity)) {
        $stmt = $pdo->prepare('SELECT id_pengguna FROM pengguna WHERE id_pengguna = :id');
        $stmt->execute(['id' => (int)$identity]);
    } else {
        $stmt = $pdo->prepare('SELECT id_pengguna FROM pengguna WHERE email = :email');
        $stmt->execute(['email' => $identity]);
    }
    $id = (int)($stmt->fetchColumn() ?: 0);
    if ($id === 0) {
        failCli('Pengguna tidak ditemukan: ' . $identity);
    }
    return $id;
}

$command = (string)($argv[1] ?? '');
if (!in_array($command, ['create', 'list', 'revoke'], true)) {
    failCli('Perintah: create | list | revoke');
}

if ($command === 'revoke') {
    $prefix = trim((string)($argv[2] ?? ''));
    if ($prefix === '') {
        failCli('Prefix token wajib diisi.');
    }
    $stmt = Database::connection()->prepare('UPDATE mcp_personal_tokens SET revoked_at = NOW() WHERE token_prefix = :prefix AND revoked_at IS NULL');
    $stmt->execute(['prefix' => $prefix]);
    echo $stmt->rowCount() > 0 ? "Token {$prefix} berhasil dicabut.\n" : "Token tidak ditemukan.\n";
    exit(0);
}

$userId = resolveUserCli((string)($argv[2] ?? ''));
$pdo = Database::connection();

if ($command === 'list') {
    $stmt = $pdo->prepare(
        'SELECT token_prefix AS prefix, label, scopes, created_at, expires_at, last_used_at, revoked_at
         FROM mcp_personal_tokens WHERE id_pengguna = :user ORDER BY created_at DESC'
    );
    $stmt->execute(['user' => $userId]);
    foreach ($stmt->fetchAll() as $row) {
        echo implode(' | ', [
            (string)$row['prefix'], (string)$row['label'], (string)$row['scopes'],
            (string)$row['created_at'], (string)($row['revoked_at'] ?? 'active'),
        ]) . "\n";
    }
    exit(0);
}

$label = trim((string)($argv[3] ?? 'Token MCP'));
$requested = TokenService::parseScopes((string)($argv[4] ?? 'finance:read finance:write'));
$days = max(0, min(365, (int)($argv[5] ?? 0)));
$scopes = TokenService::filterScopes($requested, ['finance:read', 'finance:write']);
if ($scopes === []) {
    failCli('Tidak ada scope valid yang diminta.');
}
$token = TokenService::newToken();
$stmt = $pdo->prepare(
    'INSERT INTO mcp_personal_tokens (token_hash, token_prefix, label, id_pengguna, scopes, expires_at)
     VALUES (:hash, :prefix, :label, :user, :scopes,
             CASE WHEN :days > 0 THEN NOW() + ((CAST(:days AS TEXT) || \' days\')::interval) ELSE NULL END)'
);
$stmt->execute([
    'hash' => TokenService::hash($token),
    'prefix' => substr($token, 0, 12),
    'label' => $label !== '' ? $label : 'Token MCP',
    'user' => $userId,
    'scopes' => implode(' ', $scopes),
    'days' => $days,
]);
echo "Token: {$token}\nPrefix: " . substr($token, 0, 12) . "\nScope: " . implode(' ', $scopes) . "\n";
echo "Simpan token ini; nilai mentah tidak dapat dilihat kembali.\n";
