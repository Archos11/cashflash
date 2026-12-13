<?php
declare(strict_types=1);

namespace App\Core;

use App\Mcp\McpToolFailure;

/**
 * Pembantu pengiriman respon HTTP (JSON, error terstruktur, redirect, dan unduhan file).
 */
final class Response
{
    /**
     * Saat tool MCP berjalan, kegagalan validasi model dilempar sebagai exception
     * agar dispatcher dapat membungkusnya menjadi JSON-RPC tool error, bukan exit().
     */
    private static bool $toolMode = false;

    public static function useToolMode(bool $enabled): void
    {
        self::$toolMode = $enabled;
    }

    public static function json(array $payload, int $status = 200): never
    {
        if (self::$toolMode) {
            throw new McpToolFailure(
                (string)($payload['message'] ?? 'Operasi gagal.'),
                $status,
                $payload
            );
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function fail(string $message, int $status = 422): never
    {
        self::json(['ok' => false, 'message' => $message], $status);
    }

    public static function redirect(string $location): never
    {
        header('Location: ' . $location);
        exit;
    }

    public static function downloadFile(string $path, string $originalName, string $mimeType): never
    {
        if (!is_file($path)) {
            self::fail('File bukti tidak tersedia di server.', 404);
        }
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . rawurlencode($originalName) . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }
}
