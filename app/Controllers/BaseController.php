<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/**
 * Kelas dasar Controller MVC untuk akses request, autentikasi, dan respon terstandar.
 */
abstract class BaseController
{
    public function __construct(
        protected array $config,
        protected Request $request
    ) {}

    protected function body(): array
    {
        return $this->request->body();
    }

    protected function json(array $payload, int $status = 200): never
    {
        Response::json($payload, $status);
    }

    protected function fail(string $message, int $status = 422): never
    {
        Response::fail($message, $status);
    }

    protected function requireAuth(?string $role = null): array
    {
        return Auth::requireAuth($role);
    }

    protected function audit(?int $actorId, string $action, ?string $entityType = null, ?int $entityId = null, array $metadata = []): void
    {
        Auth::auditLog($actorId, $action, $entityType, $entityId, $metadata);
    }
}
