<?php
declare(strict_types=1);

namespace App\Mcp\Http;

use App\Core\Database;

/** Penyimpanan sesi Streamable HTTP untuk era protokol handshake. */
final class SessionStore
{
    public function __construct(private int $ttl = 86400)
    {
    }

    public function create(int $userId, ?string $clientId, array $scopes, string $principal): string
    {
        $id = bin2hex(random_bytes(24));
        $stmt = Database::connection()->prepare(
            'INSERT INTO mcp_sessions (session_hash, id_pengguna, client_id, scopes, principal, expires_at)
             VALUES (:hash, :user, :client, :scopes, :principal, NOW() + ((CAST(:ttl AS TEXT) || \' seconds\')::interval))'
        );
        $stmt->execute([
            'hash' => hash('sha256', $id),
            'user' => $userId,
            'client' => $clientId,
            'scopes' => implode(' ', $scopes),
            'principal' => $principal,
            'ttl' => $this->ttl,
        ]);
        return $id;
    }

    /** @return array{id_pengguna: int, scopes: string, client_id: ?string}|null */
    public function validate(string $id, string $principal): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT id_pengguna, client_id, scopes, principal FROM mcp_sessions
             WHERE session_hash = :hash AND expires_at > NOW()'
        );
        $stmt->execute(['hash' => hash('sha256', $id)]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        if (!hash_equals((string)$row['principal'], $principal)) {
            // Sesi hanya boleh dipakai oleh principal yang sama (session hijacking guard).
            return null;
        }
        return $row;
    }

    public function delete(string $id): void
    {
        Database::connection()->prepare('DELETE FROM mcp_sessions WHERE session_hash = :hash')
            ->execute(['hash' => hash('sha256', $id)]);
    }

    public function purgeExpired(): void
    {
        Database::connection()->exec('DELETE FROM mcp_sessions WHERE expires_at <= NOW()');
    }
}
