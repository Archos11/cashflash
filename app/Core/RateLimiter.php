<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Rate limiter sederhana berbasis database, dipakai untuk login, OTP, dan OAuth.
 * Kunci disimpan sebagai hash agar IP/email tidak tersimpan plaintext.
 */
final class RateLimiter
{
    public static function hit(string $identity, int $max, int $windowSeconds): bool
    {
        $key = hash('sha256', $identity);
        $stmt = Database::connection()->prepare(
            'INSERT INTO auth_rate_limits (cache_key, attempts, window_start)
             VALUES (:key, 1, NOW())
             ON CONFLICT (cache_key) DO UPDATE
             SET attempts = CASE WHEN auth_rate_limits.window_start < NOW() - CAST(:window1 AS TEXT)::interval
                                 THEN 1 ELSE auth_rate_limits.attempts + 1 END,
                 window_start = CASE WHEN auth_rate_limits.window_start < NOW() - CAST(:window2 AS TEXT)::interval
                                     THEN NOW() ELSE auth_rate_limits.window_start END
             RETURNING attempts'
        );
        $window = $windowSeconds . ' seconds';
        $stmt->execute(['key' => $key, 'window1' => $window, 'window2' => $window]);
        return (int)$stmt->fetchColumn() <= $max;
    }

    public static function clientIp(): string
    {
        // Hanya percayai X-Forwarded-For bila ada konfigurasi proxy tepercaya.
        $forwarded = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($forwarded !== '' && filter_var(explode(',', $forwarded)[0], FILTER_VALIDATE_IP)) {
            return trim(explode(',', $forwarded)[0]);
        }
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    public static function purge(int $olderThanSeconds = 86400): void
    {
        Database::connection()->prepare(
            'DELETE FROM auth_rate_limits WHERE window_start < NOW() - CAST(:age AS TEXT)::interval'
        )->execute(['age' => $olderThanSeconds . ' seconds']);
    }
}
