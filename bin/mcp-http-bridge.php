<?php
declare(strict_types=1);

/**
 * Jembatan stdio -> Streamable HTTP untuk Claude Desktop.
 *
 * Claude Desktop hanya mendaftarkan local MCP server sebagai proses stdio.
 * Script ini dijalankan Claude, lalu meneruskan tiap pesan JSON-RPC ke
 * endpoint CashFlash yang berjalan lewat `php -S 127.0.0.1:8000 -t public`.
 *
 * Environment:
 *   MCP_URL   = http://127.0.0.1:8000/mcp.php
 *   MCP_TOKEN = cfl_.... (Personal Access Token)
 */

$url = rtrim((string)(getenv('MCP_URL') ?: 'http://127.0.0.1:8000/mcp.php'), '/');
$token = (string)(getenv('MCP_TOKEN') ?: '');
if ($token === '') {
    fwrite(STDERR, "MCP_TOKEN wajib diisi di environment.\n");
    exit(1);
}
if (!function_exists('curl_init')) {
    fwrite(STDERR, "Ekstensi PHP curl diperlukan untuk bridge ini.\n");
    exit(1);
}

$sessionId = '';
$protocolVersion = '';

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }

    $decoded = json_decode($line, true);
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json, text/event-stream',
        'Authorization: Bearer ' . $token,
    ];
    $method = '';
    if (is_array($decoded)) {
        $method = (string)($decoded['method'] ?? '');
        $bodyVersion = (string)($decoded['params']['_meta']['io.modelcontextprotocol/protocolVersion'] ?? '');
        if ($bodyVersion !== '') {
            $protocolVersion = $bodyVersion;
        }
        if ($method !== '') {
            $headers[] = 'Mcp-Method: ' . $method;
        }
        if ($method === 'tools/call' && !empty($decoded['params']['name'])) {
            $headers[] = 'Mcp-Name: ' . (string)$decoded['params']['name'];
        }
    }
    if ($sessionId !== '') {
        $headers[] = 'Mcp-Session-Id: ' . $sessionId;
    }
    if ($protocolVersion !== '') {
        $headers[] = 'MCP-Protocol-Version: ' . $protocolVersion;
    }

    $ch = curl_init($url);
    $seen = [];
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $line,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$seen): int {
            if (str_contains($headerLine, ':')) {
                [$name, $value] = explode(':', $headerLine, 2);
                $seen[strtolower(trim($name))] = trim($value);
            }
            return strlen($headerLine);
        },
    ]);
    $body = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error !== '') {
        fwrite(STDERR, 'MCP bridge curl error: ' . $error . "\n");
        echo json_encode([
            'jsonrpc' => '2.0', 'id' => is_array($decoded) ? ($decoded['id'] ?? null) : null,
            'error' => ['code' => -32603, 'message' => 'MCP server tidak dapat dihubungi: ' . $error],
        ]) . "\n";
        flush();
        continue;
    }

    if (!empty($seen['mcp-session-id'])) {
        $sessionId = (string)$seen['mcp-session-id'];
    }
    if (!empty($seen['mcp-protocol-version'])) {
        $protocolVersion = (string)$seen['mcp-protocol-version'];
    }
    if ($status >= 400) {
        fwrite(STDERR, "MCP bridge HTTP {$status} untuk method {$method}\n");
    }

    $body = is_string($body) ? trim($body) : '';
    if ($body === '') {
        continue; // notifikasi (202/204) tidak punya response body
    }
    echo $body . "\n";
    flush();
}
