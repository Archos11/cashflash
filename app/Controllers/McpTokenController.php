<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Mcp\Auth\TokenService;

/** Pengelolaan Personal Access Token MCP dari dashboard (memakai session + CSRF biasa). */
final class McpTokenController extends BaseController
{
    /** GET/POST — daftar token milik pengguna aktif. */
    public function list(): void
    {
        $me = $this->requireAuth('user');
        $stmt = Database::connection()->prepare(
            'SELECT token_prefix AS prefix, label, scopes, expires_at, last_used_at, created_at, revoked_at
             FROM mcp_personal_tokens WHERE id_pengguna = :user ORDER BY created_at DESC'
        );
        $stmt->execute(['user' => (int)$me['id']]);
        $this->json(['ok' => true, 'tokens' => $stmt->fetchAll()]);
    }

    /** POST — buat token baru; nilai mentah hanya dikembalikan sekali. */
    public function create(): void
    {
        if (empty($this->config['mcp']['pat_enabled'])) {
            $this->fail('Personal Access Token tidak aktif.', 403);
        }
        $me = $this->requireAuth('user');
        $d = $this->body();
        $label = trim((string)($d['label'] ?? 'Token MCP'));
        if ($label === '' || strlen($label) > 120) {
            $this->fail('Nama token wajib diisi dan maksimal 120 karakter.');
        }
        $requested = is_array($d['scopes'] ?? null)
            ? array_map('strval', $d['scopes'])
            : TokenService::parseScopes((string)($d['scopes'] ?? implode(' ', (array)($this->config['mcp']['scopes'] ?? []))));
        $scopes = TokenService::filterScopes($requested, (array)($this->config['mcp']['scopes'] ?? []));
        if ($scopes === []) {
            $this->fail('Pilih minimal satu scope yang valid.');
        }
        $days = max(0, min(365, (int)($d['ttl_days'] ?? 0)));
        $token = TokenService::newToken();
        $stmt = Database::connection()->prepare(
            'INSERT INTO mcp_personal_tokens (token_hash, token_prefix, label, id_pengguna, scopes, expires_at)
             VALUES (:hash, :prefix, :label, :user, :scopes,
                     CASE WHEN :days > 0 THEN NOW() + ((CAST(:days AS TEXT) || \' days\')::interval) ELSE NULL END)'
        );
        $stmt->execute([
            'hash' => TokenService::hash($token),
            'prefix' => substr($token, 0, 12),
            'label' => $label,
            'user' => (int)$me['id'],
            'scopes' => implode(' ', $scopes),
            'days' => $days,
        ]);
        Auth::auditLog((int)$me['id'], 'mcp.pat_created', 'mcp_token', null, ['label' => $label, 'scopes' => $scopes]);
        $this->json(['ok' => true, 'token' => $token, 'scopes' => $scopes, 'message' => 'Simpan token ini sekarang; tidak ditampilkan lagi.']);
    }

    /** POST — cabut token berdasarkan prefix. */
    public function revoke(): void
    {
        $me = $this->requireAuth('user');
        $d = $this->body();
        $prefix = trim((string)($d['prefix'] ?? ''));
        if ($prefix === '') {
            $this->fail('Prefix token wajib diisi.');
        }
        $stmt = Database::connection()->prepare(
            'UPDATE mcp_personal_tokens SET revoked_at = NOW()
             WHERE token_prefix = :prefix AND id_pengguna = :user AND revoked_at IS NULL'
        );
        $stmt->execute(['prefix' => $prefix, 'user' => (int)$me['id']]);
        if ($stmt->rowCount() === 0) {
            $this->fail('Token tidak ditemukan.', 404);
        }
        Auth::auditLog((int)$me['id'], 'mcp.pat_revoked', 'mcp_token', null, ['prefix' => $prefix]);
        $this->json(['ok' => true, 'message' => 'Token berhasil dicabut.']);
    }
}
