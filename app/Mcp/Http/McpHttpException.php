<?php
declare(strict_types=1);

namespace App\Mcp\Http;

use RuntimeException;

/** Error transport/otorisasi MCP yang diterjemahkan menjadi status HTTP + header. */
final class McpHttpException extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        public readonly array $payload,
        public readonly array $headers = [],
        string $message = ''
    ) {
        parent::__construct($message !== '' ? $message : (string)($payload['message'] ?? 'MCP request failed.'));
    }
}
