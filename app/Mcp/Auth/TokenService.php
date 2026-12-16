<?php
declare(strict_types=1);

namespace App\Mcp\Auth;

/** Utilitas kriptografi & scope untuk token MCP (tanpa dependency luar). */
final class TokenService
{
    public const SCOPE_READ = 'finance:read';
    public const SCOPE_WRITE = 'finance:write';

    /** Prefix resmi CashFlash untuk seluruh token MCP. */
    public const PREFIX_PAT = 'cfl_';
    public const PREFIX_OAUTH_ACCESS = 'cflo_';
    public const PREFIX_OAUTH_REFRESH = 'cflr_';
    public const PREFIX_OAUTH_CLIENT = 'cflc_';
    public const PREFIX_OAUTH_SECRET = 'cfls_';

    /**
     * Prefix lama saat aplikasi masih bernama KasFlow. Nilai ini hanya dipertahankan
     * agar token/klien yang sudah terlanjur terbit tetap dapat diautentikasi.
     */
    public const LEGACY_PAT_PREFIXES = ['kfl_'];

    /** Token PAT diawali cfl_ agar mudah dibedakan dari token OAuth. */
    public static function newToken(string $prefix = self::PREFIX_PAT): string
    {
        return $prefix . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** Memeriksa apakah sebuah token Bearer adalah Personal Access Token. */
    public static function isPat(string $token): bool
    {
        if (str_starts_with($token, self::PREFIX_PAT)) {
            return true;
        }
        foreach (self::LEGACY_PAT_PREFIXES as $legacy) {
            if (str_starts_with($token, $legacy)) {
                return true;
            }
        }
        return false;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function randomOpaque(int $bytes = 24): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** PKCE S256: BASE64URL(SHA256(ASCII(verifier))). */
    public static function pkceChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** @return string[] */
    public static function parseScopes(string $scopes): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\s+/', $scopes) ?: [])));
    }

    /**
     * @param string[] $requested
     * @param string[] $allowed
     * @return string[]
     */
    public static function filterScopes(array $requested, array $allowed): array
    {
        $granted = [];
        foreach ($requested as $scope) {
            $scope = trim((string)$scope);
            if (in_array($scope, $allowed, true) && !in_array($scope, $granted, true)) {
                $granted[] = $scope;
            }
        }
        return $granted;
    }

    public static function validRedirectUri(string $uri): bool
    {
        if ($uri === '' || str_contains($uri, '#') || !preg_match('#^https?://#i', $uri)) {
            return false;
        }
        $parts = parse_url($uri);
        if (!$parts || empty($parts['host'])) {
            return false;
        }
        if (strtolower((string)($parts['scheme'] ?? '')) === 'https') {
            return true;
        }
        // HTTP hanya diperbolehkan untuk loopback (RFC 8252).
        $host = strtolower((string)$parts['host']);
        return $host === 'localhost' || $host === '127.0.0.1' || $host === '::1';
    }

    /**
     * Audience RFC 8707 disamakan agar /mcp.php (alias lama) == /mcp (kanonik).
     * Tanpa ini, klien yang sudah terhubung gagal refresh token setelah URL MCP berubah.
     */
    public static function normalizeResource(string $resource): string
    {
        $resource = rtrim(trim($resource), '/');
        return str_ends_with($resource, '/mcp.php') ? substr($resource, 0, -4) : $resource;
    }

    /** @return string[] */
    public static function redirectUrisFromJson(?string $json): array
    {
        $decoded = is_string($json) ? json_decode($json, true) : (is_array($json) ? $json : []);
        if (!is_array($decoded)) {
            return [];
        }
        return array_values(array_filter(array_map('strval', $decoded), static fn(string $u): bool => $u !== ''));
    }
}
