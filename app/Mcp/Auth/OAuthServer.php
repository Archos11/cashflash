<?php
declare(strict_types=1);

namespace App\Mcp\Auth;

use App\Core\Database;
use RuntimeException;

/**
 * Authorization Server OAuth 2.1 minimalis untuk MCP.
 * Mendukung authorization code + PKCE S256, refresh token berputar,
 * Dynamic Client Registration (RFC 7591), dan Client ID Metadata Document.
 */
final class OAuthServer
{
    public function __construct(private array $config)
    {
    }

    /** @return array<string, mixed> */
    public function metadata(): array
    {
        $issuer = $this->issuer();
        $meta = [
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer . '/oauth/authorize.php',
            'token_endpoint' => $issuer . '/oauth/token.php',
            'revocation_endpoint' => $issuer . '/oauth/revoke.php',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'scopes_supported' => $this->config['mcp']['scopes'] ?? ['finance:read', 'finance:write'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => (bool)($this->config['mcp']['cimd_enabled'] ?? true),
        ];
        if (!empty($this->config['mcp']['dcr_enabled'])) {
            $meta['registration_endpoint'] = $issuer . '/oauth/register.php';
        }
        return $meta;
    }

    /** @return array<string, mixed> Protected Resource Metadata (RFC 9728) */
    public function resourceMetadata(): array
    {
        return [
            'resource' => $this->resource(),
            'authorization_servers' => [$this->issuer()],
            'scopes_supported' => $this->config['mcp']['scopes'] ?? ['finance:read', 'finance:write'],
            'bearer_methods_supported' => ['header'],
            'resource_name' => (string)($this->config['mcp']['name'] ?? 'CashFlash MCP'),
        ];
    }

    /**
     * Dynamic Client Registration.
     *
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    public function registerClient(array $body): array
    {
        if (empty($this->config['mcp']['dcr_enabled'])) {
            throw new RuntimeException('Dynamic Client Registration tidak aktif.', 403);
        }
        $uris = $body['redirect_uris'] ?? [];
        if (!is_array($uris) || $uris === []) {
            throw new RuntimeException('redirect_uris wajib diisi.', 400);
        }
        foreach ($uris as $uri) {
            if (!TokenService::validRedirectUri((string)$uri)) {
                throw new RuntimeException('redirect_uri tidak valid: ' . (string)$uri, 400);
            }
        }
        $method = (string)($body['token_endpoint_auth_method'] ?? 'none');
        if (!in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            throw new RuntimeException('token_endpoint_auth_method tidak didukung.', 400);
        }

        $clientId = TokenService::PREFIX_OAUTH_CLIENT . bin2hex(random_bytes(12));
        $secret = $method === 'none' ? null : TokenService::newToken(TokenService::PREFIX_OAUTH_SECRET);
        $name = trim((string)($body['client_name'] ?? 'MCP Client'));
        $name = substr($name !== '' ? $name : 'MCP Client', 0, 200);

        $stmt = Database::connection()->prepare(
            'INSERT INTO mcp_oauth_clients
             (client_id, client_secret_hash, client_name, client_type, redirect_uris, grant_types, response_types, token_endpoint_auth_method)
             VALUES (:id, :secret, :name, :type, :uris, :grants, :responses, :method)'
        );
        $stmt->execute([
            'id' => $clientId,
            'secret' => $secret === null ? null : password_hash($secret, PASSWORD_DEFAULT),
            'name' => $name,
            'type' => 'dcr',
            'uris' => json_encode(array_values($uris)),
            'grants' => json_encode(['authorization_code', 'refresh_token']),
            'responses' => json_encode(['code']),
            'method' => $method,
        ]);

        $result = [
            'client_id' => $clientId,
            'client_name' => $name,
            'redirect_uris' => array_values($uris),
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $method,
            'client_id_issued_at' => time(),
        ];
        if ($secret !== null) {
            $result['client_secret'] = $secret;
            $result['client_secret_expires_at'] = 0;
        }
        return $result;
    }

    /**
     * Ambil klien dari DB; untuk client_id berbentuk URL, fetch CIMD sekali lalu simpan.
     *
     * @return array<string, mixed>|null
     */
    public function resolveClient(string $clientId): ?array
    {
        $stmt = Database::connection()->prepare('SELECT * FROM mcp_oauth_clients WHERE client_id = :id');
        $stmt->execute(['id' => $clientId]);
        $row = $stmt->fetch();
        if ($row) {
            return $row;
        }
        if (empty($this->config['mcp']['cimd_enabled']) || !preg_match('#^https://#i', $clientId)) {
            return null;
        }
        $metadata = $this->fetchClientMetadata($clientId);
        if ($metadata === null) {
            return null;
        }
        $insert = Database::connection()->prepare(
            'INSERT INTO mcp_oauth_clients
             (client_id, client_name, client_type, metadata_url, redirect_uris, grant_types, response_types, token_endpoint_auth_method)
             VALUES (:id, :name, :type, :url, :uris, :grants, :responses, :method)
             ON CONFLICT (client_id) DO NOTHING'
        );
        $insert->execute([
            'id' => $clientId,
            'name' => substr((string)($metadata['client_name'] ?? 'MCP Client'), 0, 200),
            'type' => 'cimd',
            'url' => $clientId,
            'uris' => json_encode($metadata['redirect_uris']),
            'grants' => json_encode(['authorization_code', 'refresh_token']),
            'responses' => json_encode(['code']),
            'method' => 'none',
        ]);
        $stmt->execute(['id' => $clientId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $client
     */
    public function createAuthorizationCode(array $params, int $userId, array $client): string
    {
        $redirect = (string)($params['redirect_uri'] ?? '');
        if (!in_array($redirect, TokenService::redirectUrisFromJson((string)($client['redirect_uris'] ?? '[]')), true)) {
            throw new RuntimeException('redirect_uri tidak terdaftar.', 400);
        }
        $challenge = (string)($params['code_challenge'] ?? '');
        $method = (string)($params['code_challenge_method'] ?? '');
        if ($method !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43,128}$/', $challenge)) {
            throw new RuntimeException('PKCE S256 wajib digunakan.', 400);
        }
        $resource = TokenService::normalizeResource((string)($params['resource'] ?? $this->resource()));
        if ($resource !== TokenService::normalizeResource($this->resource())) {
            throw new RuntimeException('Parameter resource tidak sesuai dengan MCP server ini.', 400);
        }
        $requested = TokenService::parseScopes((string)($params['scope'] ?? ''));
        $scopes = $this->allowedScopesForUser($userId, $requested);
        if ($scopes === []) {
            throw new RuntimeException('Tidak ada scope yang diberikan untuk akun ini.', 403);
        }

        $code = TokenService::randomOpaque(24);
        $stmt = Database::connection()->prepare(
            'INSERT INTO mcp_oauth_codes
             (code_hash, client_id, id_pengguna, redirect_uri, scopes, code_challenge, code_challenge_method, resource, expires_at)
             VALUES (:hash, :client, :user, :redirect, :scopes, :challenge, :method, :resource, NOW() + INTERVAL \'10 minutes\')'
        );
        $stmt->execute([
            'hash' => TokenService::hash($code),
            'client' => (string)$client['client_id'],
            'user' => $userId,
            'redirect' => $redirect,
            'scopes' => implode(' ', $scopes),
            'challenge' => $challenge,
            'method' => 'S256',
            'resource' => $resource,
        ]);
        return $code;
    }

    /**
     * Tukar authorization code menjadi access + refresh token.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function exchangeCode(array $post): array
    {
        $client = $this->authenticateClient($post);
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            return $this->exchangeCodeLocked($pdo, $post, $client);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string, mixed> $post @param array<string, mixed> $client @return array<string, mixed> */
    private function exchangeCodeLocked(\PDO $pdo, array $post, array $client): array
    {
        $code = (string)($post['code'] ?? '');
        if ($code === '') {
            throw new RuntimeException('code wajib diisi.', 400);
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM mcp_oauth_codes WHERE code_hash = :hash AND used_at IS NULL AND expires_at > NOW() FOR UPDATE'
        );
        $stmt->execute(['hash' => TokenService::hash($code)]);
        $row = $stmt->fetch();
        if (!$row || (string)$row['client_id'] !== (string)$client['client_id']) {
            throw new RuntimeException('Authorization code tidak valid atau sudah dipakai.', 400);
        }
        if ((string)($post['redirect_uri'] ?? '') !== (string)$row['redirect_uri']) {
            throw new RuntimeException('redirect_uri tidak cocok.', 400);
        }
        $verifier = (string)($post['code_verifier'] ?? '');
        if ($verifier === '' || !hash_equals((string)$row['code_challenge'], TokenService::pkceChallenge($verifier))) {
            throw new RuntimeException('PKCE code_verifier tidak valid.', 400);
        }
        $resource = TokenService::normalizeResource((string)($post['resource'] ?? $row['resource']));
        if ($resource !== TokenService::normalizeResource((string)$row['resource'])) {
            throw new RuntimeException('Parameter resource tidak cocok.', 400);
        }
        $pdo->prepare('UPDATE mcp_oauth_codes SET used_at = NOW() WHERE code_hash = :hash')
            ->execute(['hash' => TokenService::hash($code)]);
        $tokens = $this->issueToken(
            (int)$row['id_pengguna'],
            (string)$client['client_id'],
            (string)$row['scopes'],
            $resource
        );
        $pdo->commit();
        return $tokens;
    }

    /**
     * Perpanjang token dengan rotasi refresh token.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function refreshToken(array $post): array
    {
        $client = $this->authenticateClient($post);
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            return $this->refreshTokenLocked($pdo, $post, $client);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** @param array<string, mixed> $post @param array<string, mixed> $client @return array<string, mixed> */
    private function refreshTokenLocked(\PDO $pdo, array $post, array $client): array
    {
        $raw = (string)($post['refresh_token'] ?? '');
        if ($raw === '') {
            throw new RuntimeException('refresh_token wajib diisi.', 400);
        }
        $hash = TokenService::hash($raw);
        $stmt = $pdo->prepare(
            'SELECT * FROM mcp_oauth_tokens WHERE refresh_hash = :hash AND revoked_at IS NULL AND refresh_expires_at > NOW() FOR UPDATE'
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();
        if (!$row || (string)$row['client_id'] !== (string)$client['client_id']) {
            throw new RuntimeException('Refresh token tidak valid.', 400);
        }
        $resource = TokenService::normalizeResource((string)($post['resource'] ?? $row['resource']));
        if ($resource !== TokenService::normalizeResource((string)$row['resource'])) {
            throw new RuntimeException('Parameter resource tidak cocok.', 400);
        }
        $pdo->prepare('UPDATE mcp_oauth_tokens SET revoked_at = NOW() WHERE token_hash = :hash')
            ->execute(['hash' => (string)$row['token_hash']]);
        $tokens = $this->issueToken(
            (int)$row['id_pengguna'],
            (string)$client['client_id'],
            (string)$row['scopes'],
            $resource
        );
        $pdo->commit();
        return $tokens;
    }

    /** @param array<string, mixed> $post */
    public function revokeToken(array $post): void
    {
        $raw = (string)($post['token'] ?? '');
        if ($raw === '') {
            return;
        }
        $hash = TokenService::hash($raw);
        Database::connection()->prepare('UPDATE mcp_oauth_tokens SET revoked_at = NOW() WHERE token_hash = :hash')
            ->execute(['hash' => $hash]);
        Database::connection()->prepare('UPDATE mcp_personal_tokens SET revoked_at = NOW() WHERE token_hash = :hash')
            ->execute(['hash' => $hash]);
    }

    /**
     * Ambil metadata klien CIMD dengan proteksi SSRF.
     *
     * @return array{client_id: string, client_name: string, redirect_uris: string[]}|null
     */
    private function fetchClientMetadata(string $url): ?array
    {
        $parts = parse_url($url);
        if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host']) || empty($parts['path'])) {
            return null;
        }
        $host = (string)$parts['host'];
        $ip = gethostbyname($host);
        if ($ip === $host || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $body = $this->httpGet($url);
        if ($body === null) {
            return null;
        }
        $data = json_decode($body, true);
        if (!is_array($data) || (string)($data['client_id'] ?? '') !== $url) {
            return null;
        }
        $uris = $data['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === []) {
            return null;
        }
        foreach ($uris as $uri) {
            if (!TokenService::validRedirectUri((string)$uri)) {
                return null;
            }
        }
        return [
            'client_id' => $url,
            'client_name' => substr((string)($data['client_name'] ?? 'MCP Client'), 0, 200),
            'redirect_uris' => array_values(array_map('strval', $uris)),
        ];
    }

    private function httpGet(string $url): ?string
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_MAXFILESIZE => 65536,
                CURLOPT_USERAGENT => 'CashFlash-MCP/1.0',
                CURLOPT_SSL_VERIFYPEER => true,
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return $body !== false && $status >= 200 && $status < 300 && strlen((string)$body) <= 65536 ? (string)$body : null;
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => 8,
            'follow_location' => 0,
            'header' => "User-Agent: CashFlash-MCP/1.0\r\n",
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        return $body !== false && strlen($body) <= 65536 ? $body : null;
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function authenticateClient(array $post): array
    {
        $clientId = (string)($post['client_id'] ?? '');
        $secret = (string)($post['client_secret'] ?? '');
        $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($secret === '' && preg_match('/^Basic\s+(.+)$/i', $header, $m)) {
            $decoded = base64_decode($m[1], true);
            if ($decoded !== false && str_contains($decoded, ':')) {
                [$id, $pass] = explode(':', $decoded, 2);
                $clientId = $clientId !== '' ? $clientId : urldecode($id);
                $secret = urldecode($pass);
            }
        }
        if ($clientId === '') {
            throw new RuntimeException('client_id wajib diisi.', 400);
        }
        $client = $this->resolveClient($clientId);
        if (!$client) {
            throw new RuntimeException('Klien OAuth tidak dikenal.', 400);
        }
        $method = (string)($client['token_endpoint_auth_method'] ?? 'none');
        if ($method !== 'none') {
            $hash = (string)($client['client_secret_hash'] ?? '');
            if ($hash === '' || $secret === '' || !password_verify($secret, $hash)) {
                throw new RuntimeException('Client authentication gagal.', 401);
            }
        }
        return $client;
    }

    /** @return array<string, mixed> */
    private function issueToken(int $userId, string $clientId, string $scopes, string $resource): array
    {
        $access = TokenService::newToken(TokenService::PREFIX_OAUTH_ACCESS);
        $refresh = TokenService::newToken(TokenService::PREFIX_OAUTH_REFRESH);
        $accessTtl = (int)($this->config['mcp']['access_ttl'] ?? 3600);
        $refreshTtl = (int)($this->config['mcp']['refresh_ttl'] ?? 2592000);

        $stmt = Database::connection()->prepare(
            'INSERT INTO mcp_oauth_tokens
             (token_hash, refresh_hash, client_id, id_pengguna, scopes, resource, expires_at, refresh_expires_at)
             VALUES (:token, :refresh, :client, :user, :scopes, :resource,
                     NOW() + ((CAST(:access_ttl AS TEXT) || \' seconds\')::interval),
                     NOW() + ((CAST(:refresh_ttl AS TEXT) || \' seconds\')::interval))'
        );
        $stmt->execute([
            'token' => TokenService::hash($access),
            'refresh' => TokenService::hash($refresh),
            'client' => $clientId,
            'user' => $userId,
            'scopes' => $scopes,
            'resource' => $resource,
            'access_ttl' => $accessTtl,
            'refresh_ttl' => $refreshTtl,
        ]);

        return [
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => $accessTtl,
            'refresh_token' => $refresh,
            'scope' => $scopes,
        ];
    }

    /**
     * @param string[] $requested
     * @return string[]
     */
    private function allowedScopesForUser(int $userId, array $requested): array
    {
        $stmt = Database::connection()->prepare('SELECT peran AS role FROM pengguna WHERE id_pengguna = :id');
        $stmt->execute(['id' => $userId]);
        $role = (string)($stmt->fetchColumn() ?: '');
        if ($role === 'monitor') {
            return TokenService::filterScopes($requested, [TokenService::SCOPE_READ]);
        }
        if ($role !== 'user') {
            return [];
        }
        return TokenService::filterScopes($requested, (array)($this->config['mcp']['scopes'] ?? []));
    }

    private function issuer(): string
    {
        return rtrim((string)($this->config['mcp']['issuer'] ?: $this->config['url'] ?? ''), '/');
    }

    private function resource(): string
    {
        return rtrim((string)($this->config['mcp']['base_url'] ?? ''), '/');
    }
}
