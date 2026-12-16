<?php
declare(strict_types=1);

namespace App\Mcp\Auth;

use App\Core\Database;
use App\Mcp\Http\McpHttpException;

/**
 * Otorisasi Bearer untuk endpoint MCP.
 * Token OAuth 2.1 dan Personal Access Token sama-sama diverifikasi terhadap DB;
 * cookie session sengaja diabaikan agar tidak ada celah CSRF pada protokol.
 */
final class TokenGuard
{
    public function __construct(private array $config)
    {
    }

    /** @return array<string, mixed> */
    public function authenticate(?string $authorization): array
    {
        $token = self::bearerToken($authorization);
        if ($token === '') {
            throw $this->unauthorized();
        }

        $hash = TokenService::hash($token);
        // Prefix hanya dipakai sebagai petunjuk jalur lookup pertama. Token yang
        // terbit sebelum rebranding (kfl_) atau sesudahnya (cfl_) sama-sama valid,
        // dan hash tetap diverifikasi ke database pada kedua tabel.
        $kind = TokenService::isPat($token) ? 'pat' : 'oauth';
        $row = $kind === 'pat' ? $this->findPat($hash) : $this->findOAuthToken($hash);
        if (!$row) {
            // Fallback lintas tabel: token OAuth lama sempat dibuat dengan prefix
            // PAT (kfl_) sehingga tidak boleh langsung ditolak.
            $kind = $kind === 'pat' ? 'oauth' : 'pat';
            $row = $kind === 'pat' ? $this->findPat($hash) : $this->findOAuthToken($hash);
        }
        $clientId = $kind === 'oauth' && $row ? (string)$row['client_id'] : null;

        if (!$row) {
            throw $this->unauthorized();
        }

        $userId = (int)$row['id_pengguna'];
        $user = $this->findUser($userId);
        if ($user === null || $user['status'] !== 'active') {
            throw new McpHttpException(403, [
                'error' => 'access_denied',
                'error_description' => 'Akun tidak aktif atau tidak ditemukan.',
            ], $this->challengeHeaders());
        }

        $scopes = TokenService::parseScopes((string)$row['scopes']);
        if ($user['role'] === 'monitor') {
            // Pemantau bersifat read-only, termasuk untuk token yang meminta write.
            $scopes = array_values(array_intersect($scopes, [TokenService::SCOPE_READ]));
        } elseif ($user['role'] !== 'user') {
            $scopes = [];
        }

        try {
            $table = $kind === 'pat' ? 'mcp_personal_tokens' : 'mcp_oauth_tokens';
            Database::connection()->prepare("UPDATE {$table} SET last_used_at = NOW() WHERE token_hash = :hash")
                ->execute(['hash' => $hash]);
        } catch (\Throwable) {
            // Statistik pemakaian tidak boleh menggagalkan request.
        }

        $issuer = rtrim((string)($this->config['mcp']['issuer'] ?? ''), '/');
        $principal = $issuer . '|' . ($clientId ?? 'pat') . '|' . $userId;

        return [
            'user_id' => $userId,
            'name' => (string)$user['nama'],
            'email' => (string)$user['email'],
            'role' => (string)$user['role'],
            'scopes' => $scopes,
            'kind' => $kind,
            'client_id' => $clientId,
            'token_hash' => $hash,
            'principal' => $principal,
        ];
    }

    public function hasScope(array $principal, string $scope): bool
    {
        return in_array($scope, $principal['scopes'] ?? [], true);
    }

    public function requireScope(array $principal, string $scope): void
    {
        if (!$this->hasScope($principal, $scope)) {
            throw new McpHttpException(403, [
                'error' => 'insufficient_scope',
                'error_description' => 'Token tidak memiliki scope ' . $scope . '.',
                'scope' => $scope,
            ], $this->challengeHeaders($scope));
        }
    }

    public static function bearerToken(?string $header): string
    {
        if (!is_string($header) || !preg_match('/^Bearer\s+(.+)$/i', trim($header), $m)) {
            return '';
        }
        return trim($m[1]);
    }

    private function findPat(string $hash): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id_pengguna, scopes FROM mcp_personal_tokens
             WHERE token_hash = :hash AND revoked_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())'
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function findOAuthToken(string $hash): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id_pengguna, client_id, scopes, resource FROM mcp_oauth_tokens
             WHERE token_hash = :hash AND revoked_at IS NULL AND expires_at > NOW()'
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        // Audience binding (RFC 8707): token hanya berlaku untuk resource ini.
        // Alias lama /mcp.php disamakan dengan /mcp agar token yang sudah terbit tetap valid.
        $resource = TokenService::normalizeResource((string)$row['resource']);
        $expected = TokenService::normalizeResource((string)($this->config['mcp']['base_url'] ?? ''));
        if ($resource !== $expected) {
            return null;
        }
        return $row;
    }

    private function findUser(int $userId): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id_pengguna AS id, nama, email, peran AS role, status FROM pengguna WHERE id_pengguna = :id'
        );
        $stmt->execute(['id' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function unauthorized(): McpHttpException
    {
        return new McpHttpException(401, [
            'error' => 'invalid_token',
            'error_description' => 'Bearer token diperlukan untuk mengakses MCP.',
        ], $this->challengeHeaders());
    }

    /** @return array<string, string> */
    private function challengeHeaders(?string $scope = null): array
    {
        $issuer = rtrim((string)($this->config['mcp']['issuer'] ?? ''), '/');
        $metadata = $issuer . '/.well-known/oauth-protected-resource';
        $parts = ['resource_metadata="' . $metadata . '"'];
        if ($scope !== null) {
            $parts[] = 'error="insufficient_scope"';
            $parts[] = 'scope="' . $scope . '"';
        } else {
            $parts[] = 'scope="' . implode(' ', (array)($this->config['mcp']['scopes'] ?? [])) . '"';
        }
        return ['WWW-Authenticate' => 'Bearer ' . implode(', ', $parts)];
    }
}
