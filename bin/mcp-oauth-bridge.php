<?php
declare(strict_types=1);

/**
 * Jembatan stdio -> Streamable HTTP dengan OAuth 2.1 + PKCE untuk Claude Desktop.
 *
 * Tidak ada token statis di konfigurasi Claude. Saat pertama kali dijalankan,
 * script membuka browser agar pengguna login ke CashFlash & menyetujui akses,
 * lalu menyimpan access/refresh token ke MCP_TOKEN_FILE. Token di-refresh
 * otomatis. Untuk mengganti akun: hapus file token, restart Claude Desktop,
 * lalu login lagi dengan akun yang diinginkan.
 *
 * Environment:
 *   MCP_URL        = http://127.0.0.1:8000/mcp.php
 *   MCP_ISSUER     = http://127.0.0.1:8000
 *   MCP_TOKEN_FILE = C:/.../storage/private/mcp/claude-desktop-oauth.json
 */

$url = rtrim((string)(getenv('MCP_URL') ?: 'http://127.0.0.1:8000/mcp.php'), '/');
$issuer = rtrim((string)(getenv('MCP_ISSUER') ?: ''), '/');
if ($issuer === '') {
    $parts = parse_url($url);
    $issuer = $parts ? ($parts['scheme'] ?? 'http') . '://' . ($parts['host'] ?? '127.0.0.1')
        . (!empty($parts['port']) ? ':' . $parts['port'] : '') : 'http://127.0.0.1:8000';
}
$tokenFile = (string)(getenv('MCP_TOKEN_FILE') ?: dirname(__DIR__) . '/storage/private/mcp/claude-desktop-oauth.json');
$registerUrl = $issuer . '/oauth/register.php';
$authorizeUrl = $issuer . '/oauth/authorize.php';
$tokenUrl = $issuer . '/oauth/token.php';

if (!function_exists('curl_init')) {
    fwrite(STDERR, "Ekstensi PHP curl diperlukan untuk bridge OAuth.\n");
    exit(1);
}

/** @return array{status:int, json:array<string,mixed>} */
function httpRequest(string $url, string $method, ?array $form = null, ?array $json = null, array $extra = []): array
{
    $ch = curl_init($url);
    $headers = $extra;
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
    } elseif ($form !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $raw = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error !== '') {
        throw new RuntimeException('HTTP request gagal: ' . $error);
    }
    return ['status' => $status, 'json' => json_decode($raw, true) ?: []];
}

function b64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function saveToken(string $file, array $data): void
{
    $dir = dirname($file);
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    chmod($file, 0600);
}

function loadToken(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($file), true);
    return is_array($data) ? $data : null;
}

/** @return array<string, mixed> */
function authorizeInteractive(string $registerUrl, string $authorizeUrl, string $tokenUrl, string $resource, string $file): array
{
    $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException('Gagal membuat listener loopback: ' . $errstr);
    }
    $address = (string)stream_socket_get_name($socket, false);
    $port = (int)substr($address, strrpos($address, ':') + 1);
    $redirect = 'http://127.0.0.1:' . $port . '/callback';

    $reg = httpRequest($registerUrl, 'POST', null, [
        'client_name' => 'CashFlash Claude Desktop',
        'redirect_uris' => [$redirect],
        'token_endpoint_auth_method' => 'none',
        'grant_types' => ['authorization_code', 'refresh_token'],
        'response_types' => ['code'],
    ]);
    $clientId = (string)($reg['json']['client_id'] ?? '');
    if ($clientId === '') {
        throw new RuntimeException('DCR gagal: HTTP ' . $reg['status'] . ' ' . json_encode($reg['json']));
    }

    $verifier = b64url(random_bytes(32));
    $challenge = b64url(hash('sha256', $verifier, true));
    $state = b64url(random_bytes(16));
    $query = http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => 'finance:read finance:write',
        'state' => $state,
        'code_challenge' => $challenge,
        'code_challenge_method' => 'S256',
        'resource' => $resource,
    ]);
    $openUrl = $authorizeUrl . '?' . $query;
    $urlFile = dirname($file) . '/last-auth-url.txt';
    if (!is_dir(dirname($urlFile))) {
        mkdir(dirname($urlFile), 0777, true);
    }
    @file_put_contents($urlFile, $openUrl);
    fwrite(STDERR, "Buka browser untuk login CashFlash & setujui akses MCP:\n{$openUrl}\n");
    if (strtoupper(PHP_OS_FAMILY) === 'WINDOWS') {
        $cmd = 'start "" "' . str_replace('"', '\\"', $openUrl) . '"';
        @pclose(@popen($cmd, 'r'));
    } else {
        @pclose(@popen('xdg-open ' . escapeshellarg($openUrl) . ' >/dev/null 2>&1 &', 'r'));
    }

    $code = '';
    $deadline = time() + 300;
    while (time() < $deadline) {
        $read = [$socket];
        $write = null;
        $except = null;
        if (@stream_select($read, $write, $except, 5) === 1) {
            $client = @stream_socket_accept($socket, 5);
            if ($client === false) {
                continue;
            }
            $request = '';
            while (($chunk = fgets($client, 8192)) !== false) {
                $request .= $chunk;
                if (str_ends_with(trim($chunk), '')) {
                    break;
                }
            }
            $parts = explode(' ', trim((string)strtok($request, "\r\n")));
            $target = (string)($parts[1] ?? '');
            $queryString = (string)(parse_url($target, PHP_URL_QUERY) ?? '');
            parse_str($queryString, $callback);
            if (($callback['state'] ?? '') === $state && !empty($callback['code'])) {
                $code = (string)$callback['code'];
            }
            $html = $code !== ''
                ? '<h2>Autorisasi berhasil.</h2><p>Silakan tutup tab ini dan kembali ke Claude Desktop.</p>'
                : '<h2>Autorisasi gagal.</h2><p>Silakan tutup tab ini lalu ulangi dari Claude Desktop.</p>';
            fwrite($client, "HTTP/1.1 200 OK\r\nContent-Type: text/html; charset=utf-8\r\nConnection: close\r\n\r\n" . $html);
            fclose($client);
            if ($code !== '') {
                break;
            }
        }
    }
    fclose($socket);
    if ($code === '') {
        throw new RuntimeException('Autorisasi tidak selesai dalam 5 menit.');
    }

    $exchange = httpRequest($tokenUrl, 'POST', [
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => $redirect,
        'client_id' => $clientId,
        'code_verifier' => $verifier,
        'resource' => $resource,
    ]);
    $tokens = $exchange['json'] ?? [];
    if (empty($tokens['access_token'])) {
        throw new RuntimeException('Token exchange gagal: HTTP ' . $exchange['status'] . ' ' . json_encode($tokens));
    }
    $data = [
        'client_id' => $clientId,
        'access_token' => (string)$tokens['access_token'],
        'refresh_token' => (string)($tokens['refresh_token'] ?? ''),
        'expires_at' => time() + (int)($tokens['expires_in'] ?? 3600),
        'scopes' => (string)($tokens['scope'] ?? ''),
        'resource' => $resource,
    ];
    saveToken($file, $data);
    return $data;
}

/** @return array<string, mixed> */
function validToken(string $file, string $tokenUrl, string $resource): array
{
    $data = loadToken($file);
    if ($data === null || empty($data['access_token'])) {
        throw new RuntimeException('Belum ada token tersimpan.');
    }
    if ((int)($data['expires_at'] ?? 0) > time() + 30) {
        return $data;
    }
    if (empty($data['refresh_token'])) {
        throw new RuntimeException('Token kedaluwarsa dan tidak ada refresh token. Hapus file token untuk login ulang.');
    }
    $refreshed = httpRequest($tokenUrl, 'POST', [
        'grant_type' => 'refresh_token',
        'refresh_token' => (string)$data['refresh_token'],
        'client_id' => (string)$data['client_id'],
        'resource' => $resource,
    ]);
    $tokens = $refreshed['json'] ?? [];
    if (empty($tokens['access_token'])) {
        throw new RuntimeException('Refresh token gagal. Hapus file token untuk login ulang.');
    }
    $data['access_token'] = (string)$tokens['access_token'];
    $data['refresh_token'] = (string)($tokens['refresh_token'] ?? $data['refresh_token']);
    $data['expires_at'] = time() + (int)($tokens['expires_in'] ?? 3600);
    saveToken($file, $data);
    return $data;
}

/** @return array{status:int, headers:array<string,string>, body:string} */
function callMcp(string $url, string $line, string $accessToken, array $forward, array &$state): array
{
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json, text/event-stream',
        'Authorization: Bearer ' . $accessToken,
    ];
    foreach ($forward as $h) {
        $headers[] = $h;
    }
    if (!empty($state['session'])) {
        $headers[] = 'Mcp-Session-Id: ' . $state['session'];
    }
    if (!empty($state['version'])) {
        $headers[] = 'MCP-Protocol-Version: ' . $state['version'];
    }
    $ch = curl_init($url);
    $seen = [];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $line,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => static function ($c, string $headerLine) use (&$seen): int {
            if (str_contains($headerLine, ':')) {
                [$name, $value] = explode(':', $headerLine, 2);
                $seen[strtolower(trim($name))] = trim($value);
            }
            return strlen($headerLine);
        },
    ]);
    $body = (string)curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    if ($error !== '') {
        throw new RuntimeException('MCP request gagal: ' . $error);
    }
    if (!empty($seen['mcp-session-id'])) {
        $state['session'] = (string)$seen['mcp-session-id'];
    }
    if (!empty($seen['mcp-protocol-version'])) {
        $state['version'] = (string)$seen['mcp-protocol-version'];
    }
    return ['status' => $status, 'headers' => $seen, 'body' => $body];
}

$state = ['session' => '', 'version' => ''];
$tokens = null;

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }

    $decoded = json_decode($line, true);
    $forward = [];
    if (is_array($decoded)) {
        $method = (string)($decoded['method'] ?? '');
        $bodyVersion = (string)($decoded['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '');
        if ($bodyVersion !== '') {
            $state['version'] = $bodyVersion;
        }
        if ($method !== '') {
            $forward[] = 'Mcp-Method: ' . $method;
        }
        if ($method === 'tools/call' && !empty($decoded['params']['name'])) {
            $forward[] = 'Mcp-Name: ' . (string)$decoded['params']['name'];
        }
    }

    try {
        if ($tokens === null) {
            $tokens = validToken($tokenFile, $tokenUrl, $url);
        }
        $response = callMcp($url, $line, (string)$tokens['access_token'], $forward, $state);
        if ($response['status'] === 401) {
            // Token dicabut di sisi server: paksa login ulang.
            @unlink($tokenFile);
            $tokens = authorizeInteractive($registerUrl, $authorizeUrl, $tokenUrl, $url, $tokenFile);
            $state = ['session' => '', 'version' => ''];
            $response = callMcp($url, $line, (string)$tokens['access_token'], $forward, $state);
        }
        if (trim($response['body']) === '') {
            continue;
        }
        echo trim($response['body']) . "\n";
        flush();
    } catch (Throwable $e) {
        fwrite(STDERR, 'MCP OAuth bridge: ' . $e->getMessage() . "\n");
        try {
            $tokens = authorizeInteractive($registerUrl, $authorizeUrl, $tokenUrl, $url, $tokenFile);
            $state = ['session' => '', 'version' => ''];
            $response = callMcp($url, $line, (string)$tokens['access_token'], $forward, $state);
            if (trim($response['body']) !== '') {
                echo trim($response['body']) . "\n";
                flush();
            }
        } catch (Throwable $retry) {
            fwrite(STDERR, 'MCP OAuth bridge retry gagal: ' . $retry->getMessage() . "\n");
            echo json_encode([
                'jsonrpc' => '2.0',
                'id' => is_array($decoded) ? ($decoded['id'] ?? null) : null,
                'error' => ['code' => -32001, 'message' => 'Autorisasi CashFlash gagal: ' . $retry->getMessage()],
            ]) . "\n";
            flush();
        }
    }
}
