<?php
declare(strict_types=1);

namespace App\Mcp;

use RuntimeException;

/**
 * Kegagalan validasi/domain di dalam tool MCP.
 * Dilempar oleh App\Core\Response saat mode tool aktif agar tidak menghentikan proses.
 */
final class McpToolFailure extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $httpStatus = 422,
        public readonly array $payload = []
    ) {
        parent::__construct($message);
    }
}
