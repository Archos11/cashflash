<?php
declare(strict_types=1);

/**
 * Adapter stdio untuk klien MCP lokal (Claude Desktop, Cursor, Claude Code).
 * Memakai dispatcher dan tool yang sama dengan endpoint HTTP.
 *
 * Konfigurasi klien:
 *   command: php
 *   args:    ["C:/path/cashflash/bin/mcp-stdio.php"]
 *   env:     { "MCP_TOKEN": "cfl_...." }
 */

require dirname(__DIR__) . '/app/bootstrap-mcp.php';

use App\Mcp\Auth\TokenGuard;
use App\Mcp\Http\SessionStore;
use App\Mcp\JsonRpc;
use App\Mcp\ToolRegistry;

if (empty($config['mcp']['enabled'])) {
    fwrite(STDERR, "MCP dinonaktifkan di konfigurasi.\n");
    exit(1);
}
$token = getenv('MCP_TOKEN') ?: '';
if ($token === '') {
    fwrite(STDERR, "Environment MCP_TOKEN wajib diisi dengan Personal Access Token.\n");
    exit(1);
}

$dispatcher = new JsonRpc($config, new TokenGuard($config), new ToolRegistry(), new SessionStore());
$sessionId = '';

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }
    $decoded = json_decode($line, true);
    $server = [
        'REQUEST_METHOD' => 'POST',
        'HTTP_AUTHORIZATION' => 'Bearer ' . $token,
        'HTTP_ACCEPT' => 'application/json, text/event-stream',
    ];
    // stdio tidak membawa header HTTP, jadi session id dari initialize
    // disimpan lokal dan disuntikkan ke request berikutnya.
    if ($sessionId !== '') {
        $server['HTTP_MCP_SESSION_ID'] = $sessionId;
    }
    if (is_array($decoded)) {
        if (!empty($decoded['params']['_meta']['io.modelcontextprotocol/protocolVersion'])) {
            $server['HTTP_MCP_PROTOCOL_VERSION'] = (string)$decoded['params']['_meta']['io.modelcontextprotocol/protocolVersion'];
            $server['HTTP_MCP_METHOD'] = (string)($decoded['method'] ?? '');
            if (($decoded['method'] ?? '') === 'tools/call' && !empty($decoded['params']['name'])) {
                $server['HTTP_MCP_NAME'] = (string)$decoded['params']['name'];
            }
        }
        if (empty($server['HTTP_MCP_METHOD']) && !empty($decoded['method'])) {
            $server['HTTP_MCP_METHOD'] = (string)$decoded['method'];
        }
        if (($decoded['method'] ?? '') === 'tools/call' && !empty($decoded['params']['name'])) {
            $server['HTTP_MCP_NAME'] = (string)$decoded['params']['name'];
        }
    }

    $result = $dispatcher->handle($server, $line);
    foreach ($result['headers'] ?? [] as $name => $value) {
        if (strtolower((string)$name) === 'mcp-session-id') {
            $sessionId = (string)$value;
        }
    }
    if (in_array((int)$result['status'], [202, 204], true) || $result['body'] === null) {
        continue;
    }
    echo json_encode($result['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
    flush();
}
