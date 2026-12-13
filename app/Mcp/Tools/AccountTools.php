<?php
declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Core\Response;
use App\Models\AccountModel;

/** Tool MCP untuk rekening/kas. */
final class AccountTools
{
    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function listAccounts(int $userId, array $args, array $config): array
    {
        return ['accounts' => (new AccountModel())->listActiveByUser($userId)];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function createAccount(int $userId, array $args, array $config): array
    {
        $id = (new AccountModel())->save($userId, $args);
        return ['id' => $id, 'message' => 'Akun berhasil dibuat.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function updateAccount(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id wajib diisi.');
        }
        $id = (int)$args['id'];
        (new AccountModel())->save($userId, $args);
        return ['id' => $id, 'message' => 'Akun berhasil diperbarui.'];
    }

    /** @param array<string, mixed> $args @param array<string, mixed> $config @return array<string, mixed> */
    public function archiveAccount(int $userId, array $args, array $config): array
    {
        if (empty($args['id'])) {
            Response::fail('Parameter id wajib diisi.');
        }
        $id = (int)$args['id'];
        (new AccountModel())->archive($userId, $id);
        return ['id' => $id, 'message' => 'Akun berhasil diarsipkan.'];
    }
}
