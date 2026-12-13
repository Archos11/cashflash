<?php
declare(strict_types=1);

/** Discovery endpoint: AS metadata (RFC 8414) & Protected Resource Metadata (RFC 9728). */

require dirname(__DIR__, 2) . '/app/bootstrap-mcp.php';

use App\Mcp\Auth\OAuthServer;
use App\Mcp\Http\Responder;

$server = new OAuthServer($config);
$uri = strtolower(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');

if (str_contains($uri, 'oauth-protected-resource')) {
    Responder::json($server->resourceMetadata(), 200, \App\Mcp\Http\OAuthResponder::corsHeaders());
}
Responder::json($server->metadata(), 200, \App\Mcp\Http\OAuthResponder::corsHeaders());
