<?php
declare(strict_types=1);

/** OAuth 2.1 token endpoint: authorization_code & refresh_token (PKCE S256). */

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
    $server = new OAuthServer($config);
    $grant = (string)($_POST['grant_type'] ?? '');
    $response = match ($grant) {
        'authorization_code' => $server->exchangeCode($_POST),
        'refresh_token' => $server->refreshToken($_POST),
        default => throw new RuntimeException('grant_type tidak didukung.', 400),
    };
    Responder::json($response, 200, OAuthResponder::corsHeaders());
} catch (Throwable $e) {
    OAuthResponder::fail($e, OAuthResponder::corsHeaders());
}
