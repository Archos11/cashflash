<?php
declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Pengelola sesi autentikasi, CSRF protection, otorisasi role, dan audit log.
 */
final class Auth
{
    private static ?array $cachedUser = null;

    public static function startSession(array $config): void
    {
        if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {
            session_name((string)($config['session_name'] ?? 'cashflash_session'));
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                // Reverse proxy (Nginx/Railway/Render/Heroku) mengakhiri TLS di depan,
                // jadi HTTPS juga harus terdeteksi lewat header forwarded.
                'secure' => self::isHttps(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            ini_set('session.use_strict_mode', '1');
            ini_set('session.gc_maxlifetime', (string)max(600, (int)($config['session_lifetime'] ?? 7200)));
            session_start();
        }
    }

    /** Terdeteksi HTTPS langsung maupun lewat reverse proxy / load balancer. */
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($forwardedProto === 'https') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
            return true;
        }
        return (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    public static function csrfToken(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function requireCsrf(): void
    {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!$token || !hash_equals(self::csrfToken(), $token)) {
            Response::json(['ok' => false, 'message' => 'Token keamanan tidak valid. Muat ulang halaman.'], 419);
        }
    }

    /** Putar token CSRF setelah perubahan status autentikasi/kredensial. */
    public static function rotateCsrf(): void
    {
        unset($_SESSION['_csrf']);
        self::csrfToken();
    }

    public static function currentUser(bool $refresh = false): ?array
    {
        if (empty($_SESSION['user_id'])) {
            return null;
        }
        if (!$refresh && self::$cachedUser !== null) {
            return self::$cachedUser;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT id_pengguna AS id, nama AS name, email, peran AS role, status, terkunci_sampai AS locked_until, dibuat_pada AS created_at FROM pengguna WHERE id_pengguna = :id');
        $stmt->execute(['id' => $_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user) {
            $_SESSION = [];
            self::$cachedUser = null;
            return null;
        }

        if ($user['locked_until'] && strtotime((string)$user['locked_until']) <= time()) {
            $pdo->prepare("UPDATE pengguna SET status = 'active', terkunci_sampai = NULL WHERE id_pengguna = :id AND status = 'suspended'")
                ->execute(['id' => $user['id']]);
            $user['status'] = 'active';
            $user['locked_until'] = null;
        }

        self::$cachedUser = $user;
        return self::$cachedUser;
    }

    public static function requireAuth(?string $role = null): array
    {
        $user = self::currentUser();
        if (!$user) {
            Response::json(['ok' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
        }
        if ($user['status'] !== 'active') {
            Response::json(['ok' => false, 'message' => 'Akun sedang ditangguhkan sampai ' . ($user['locked_until'] ?? 'waktu yang ditentukan') . '.'], 403);
        }
        if ($role !== null && $user['role'] !== $role) {
            Response::json(['ok' => false, 'message' => 'Akses tidak diizinkan untuk role ini.'], 403);
        }
        return $user;
    }

    public static function requireRoles(array $roles): array
    {
        $user = self::requireAuth();
        if (!in_array($user['role'], $roles, true)) {
            Response::json(['ok' => false, 'message' => 'Akses tidak diizinkan.'], 403);
        }
        return $user;
    }

    public static function loginUser(int $userId): void
    {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['login_attempts'] = 0;
        self::$cachedUser = null;
    }

    public static function logoutUser(): void
    {
        $me = self::currentUser();
        if ($me) {
            self::auditLog((int)$me['id'], 'auth.logout', 'user', (int)$me['id']);
        }
        $_SESSION = [];
        self::$cachedUser = null;
        if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool)$params['secure'],
                'httponly' => true,
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function auditLog(?int $actorId, string $action, ?string $entityType = null, ?int $entityId = null, array $metadata = []): void
    {
        $sql = 'INSERT INTO log_aktivitas (id_pelaku, aksi, jenis_entitas, id_entitas, metadata, alamat_ip, agen_pengguna)
                VALUES (:actor, :action, :type, :entity, CAST(:metadata AS jsonb), :ip, :ua)';
        // Kolom alamat_ip bertipe inet. CLI/stdio tidak punya REMOTE_ADDR, dan
        // proxy bisa mengirim nilai aneh, jadi simpan NULL bila bukan IP valid.
        $ip = RateLimiter::clientIp();
        $params = [
            'actor' => $actorId,
            'action' => $action,
            'type' => $entityType,
            'entity' => $entityId,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE),
            'ip' => filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            'ua' => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
        ];

        try {
            Database::connection()->prepare($sql)->execute($params);
            return;
        } catch (Throwable $e) {
            // Pelaku bisa saja sudah dihapus (FK ON DELETE SET NULL). Jangan biarkan
            // audit gagal hanya karena id_pelaku tidak lagi ada di tabel pengguna.
            if ($actorId !== null && str_contains($e->getMessage(), 'log_aktivitas_id_pelaku_fkey')) {
                try {
                    $params['actor'] = null;
                    Database::connection()->prepare($sql)->execute($params);
                    return;
                } catch (Throwable $retryError) {
                    error_log('Audit log retry failure: ' . $retryError->getMessage());
                    return;
                }
            }
            error_log('Audit log failure: ' . $e->getMessage());
        }
    }
}
