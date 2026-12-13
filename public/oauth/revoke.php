<?php
declare(strict_types=1);

/** Token revocation (RFC 7009). */

require dirname(__DIR__, 2) . '/app/bootstrap-mcp.php';

use App\Mcp\Auth\OAuthServer;
use App\Mcp\Http\OAuthResponder;
use App\Mcp\Http\Responder;

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS') {
    OAuthResponder::preflight();
}
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    Responder::json(['error' => 'invalid_request', 'error_description' => 'POST required.'], 405, ['Allow' => 'POST'] + OAuthResponder::corsHeaders());
}

try {
    (new OAuthServer($config))->revokeToken($_POST);
    Responder::json([], 200, OAuthResponder::corsHeaders());
} catch (Throwable $e) {
    OAuthResponder::fail($e, OAuthResponder::corsHeaders());
}
