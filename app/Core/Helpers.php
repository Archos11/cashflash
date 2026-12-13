<?php
declare(strict_types=1);

/**
 * Helper kompatibilitas global CashFlash.
 * Fungsi: Menyediakan fungsi-fungsi ringkas yang mendelegasikan ke kelas App\Core & App\Models.
 * Dimuat oleh app/bootstrap.php agar seluruh entry point mendapatkan helper yang sama.
 */

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validation;
use App\Core\View;
use App\Models\AccountModel;
use App\Models\MonitorModel;
use App\Models\TransactionModel;

function db(): PDO
{
    return Database::connection();
}

function json_response(array $payload, int $status = 200): never
{
    Response::json($payload, $status);
}

function request_json(): array
{
    return (new Request())->json();
}

function csrf_token(): string
{
    return Auth::csrfToken();
}

function require_csrf(): void
{
    Auth::requireCsrf();
}

function current_user(bool $refresh = false): ?array
{
    return Auth::currentUser($refresh);
}

function require_auth(?string $role = null): array
{
    return Auth::requireAuth($role);
}

function require_roles(array $roles): array
{
    return Auth::requireRoles($roles);
}

function audit_log(?int $actorId, string $action, ?string $entityType = null, ?int $entityId = null, array $metadata = []): void
{
    Auth::auditLog($actorId, $action, $entityType, $entityId, $metadata);
}

function fail(string $message, int $status = 422): never
{
    Response::fail($message, $status);
}

function text_length(string $value): int
{
    return Validation::textLength($value);
}

function valid_date(string $value): bool
{
    return Validation::validDate($value);
}

function e(?string $value): string
{
    return View::escape($value);
}

function money_idr(float|int|string|null $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function ensure_monitor_invite(int $monitorId): array
{
    return (new MonitorModel())->ensureInvite($monitorId);
}

function owned_account(int $userId, int $accountId, bool $lock = false): array
{
    return (new AccountModel())->findOwned($userId, $accountId, $lock);
}

function normalize_category(string $raw, string $type = 'expense'): string
{
    return Validation::normalizeCategory($raw, $type);
}

function create_transaction(int $userId, array $data): int
{
    return (new TransactionModel())->create($userId, $data);
}

function adjust_transaction_balance(int $userId, string $type, float $amount, int $accountId, ?int $destinationId, bool $reverse = false): void
{
    (new TransactionModel())->adjustBalance($userId, $type, $amount, $accountId, $destinationId, $reverse);
}

function linked_owner(int $monitorId, int $linkId): array
{
    return (new MonitorModel())->linkedOwner($monitorId, $linkId);
}
