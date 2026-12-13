<?php
declare(strict_types=1);

/** Dynamic Client Registration (RFC 7591). */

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
    $raw = file_get_contents('php://input', false, null, 0, 65537);
    if (is_string($raw) && strlen($raw) > 65536) {
        throw new RuntimeException('Request body terlalu besar.', 413);
    }
    $body = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($body)) {
        throw new RuntimeException('Body harus JSON.', 400);
    }
    Responder::json((new OAuthServer($config))->registerClient($body), 201, OAuthResponder::corsHeaders());
} catch (Throwable $e) {
    OAuthResponder::fail($e, OAuthResponder::corsHeaders());
}
