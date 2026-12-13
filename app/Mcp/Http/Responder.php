<?php
declare(strict_types=1);

namespace App\Mcp\Http;

/**
 * Pengirim respons HTTP untuk endpoint MCP & OAuth (JSON / JSON-RPC / 202 / 204).
 */
final class Responder
{
    /** @param array<string, string> $headers */
    public static function emit(array $result): never
    {
        foreach ($result['headers'] ?? [] as $name => $value) {
            header($name . ': ' . $value);
        }
        http_response_code((int)($result['status'] ?? 200));
        if (!array_key_exists('body', $result) || $result['body'] === null) {
            exit;
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode(
            $result['body'],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        exit;
    }

    public static function json(array $payload, int $status = 200, array $headers = []): never
    {
        self::emit(['status' => $status, 'headers' => $headers, 'body' => $payload]);
    }

    public static function jsonRpcResult(mixed $id, array $result, array $headers = []): never
    {
        self::json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200, $headers);
    }

    public static function jsonRpcError(mixed $id, int $code, string $message, int $status = 200, array $headers = []): never
    {
        self::json([
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ], $status, $headers);
    }

    /** Notifikasi JSON-RPC tidak memiliki respons body (HTTP 202 Accepted). */
    public static function accepted(array $headers = []): never
    {
        self::emit(['status' => 202, 'headers' => $headers, 'body' => null]);
    }

    public static function noContent(array $headers = []): never
    {
        self::emit(['status' => 204, 'headers' => $headers, 'body' => null]);
    }

    /** @param array<string, string> $headers */
    public static function html(string $html, int $status = 200, array $headers = []): never
    {
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo $html;
        exit;
    }
}
