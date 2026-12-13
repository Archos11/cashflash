<?php
declare(strict_types=1);

/**
 * Endpoint MCP Streamable HTTP (satu URL untuk POST/GET/DELETE).
 * Autentikasi: Authorization: Bearer <token OAuth 2.1 atau Personal Access Token>.
 */

require dirname(__DIR__) . '/app/bootstrap-mcp.php';

use App\Mcp\Auth\TokenGuard;
use App\Mcp\Http\Responder;
use App\Mcp\Http\SessionStore;
use App\Mcp\JsonRpc;
use App\Mcp\ToolRegistry;

if (empty($config['mcp']['enabled'])) {
    Responder::json(['error' => 'MCP is disabled.'], 404);
}

$maxBodyBytes = (int)($config['mcp']['max_body_bytes'] ?? 1048576);
// Read only one byte past the configured cap so chunked uploads cannot exhaust
// memory before the dispatcher gets a chance to reject them.
$raw = file_get_contents('php://input', false, null, 0, $maxBodyBytes + 1);
$dispatcher = new JsonRpc(
    $config,
    new TokenGuard($config),
    new ToolRegistry(),
    new SessionStore()
);

Responder::emit($dispatcher->handle($_SERVER, $raw === false ? '' : $raw));
