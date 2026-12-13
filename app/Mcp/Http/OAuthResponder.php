<?php
declare(strict_types=1);

namespace App\Mcp\Http;

use Throwable;

/** Penerjemah error OAuth ke RFC 6749 error response. */
final class OAuthResponder
{
    /** CORS is public here: these endpoints carry no browser cookies. */
    public static function corsHeaders(): array
    {
        return [
            'Access-Control-Allow-Origin' => '*',
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Authorization, Content-Type',
            'Access-Control-Expose-Headers' => 'WWW-Authenticate',
            'Vary' => 'Origin',
        ];
    }

    public static function preflight(): never
    {
        Responder::noContent(self::corsHeaders());
    }

    public static function fail(Throwable $e, array $headers = []): never
    {
        $status = $e->getCode();
        $status = in_array($status, [400, 401, 403, 413], true) ? $status : 500;
        $error = match ($status) {
            400 => 'invalid_request',
            401 => 'invalid_client',
            403 => 'access_denied',
            413 => 'invalid_request',
            default => 'server_error',
        };
        $payload = [
            'error' => $error,
            'error_description' => $status === 500
                ? 'Terjadi kesalahan pada server OAuth.'
                : $e->getMessage(),
        ];
        if ($status === 500) {
            error_log(sprintf('OAuth error at %s:%d: %s', $e->getFile(), $e->getLine(), $e->getMessage()));
        }
        Responder::json($payload, $status, $headers);
    }
}
