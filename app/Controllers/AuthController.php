<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\RateLimiter;
use App\Core\Validation;
use App\Models\MonitorModel;
use App\Models\UserModel;
use App\Services\MailerService;
use Throwable;

/**
 * Controller autentikasi, registrasi, profil, dan reset kata sandi OTP.
 */
final class AuthController extends BaseController
{
    public function csrf(): void
    {
        $this->json(['ok' => true, 'csrf' => Auth::csrfToken()]);
    }

    public function me(): void
    {
        $this->json(['ok' => true, 'user' => Auth::currentUser(true)]);
    }

    public function register(): void
    {
        $d = $this->body();
        $name = trim((string)($d['name'] ?? ''));
        $email = strtolower(trim((string)($d['email'] ?? '')));
        $password = (string)($d['password'] ?? '');
        $role = (string)($d['role'] ?? 'user');

        if (Validation::textLength($name) < 2 || Validation::textLength($name) > 120) {
            $this->fail('Nama minimal 2 dan maksimal 120 karakter.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail('Alamat email tidak valid.');
        }
        if (strlen($password) < 10) {
            $this->fail('Password minimal 10 karakter.');
        }
        if (!in_array($role, ['user', 'monitor'], true)) {
            $this->fail('Role pendaftaran tidak valid.');
        }

        $id = (new UserModel())->register($name, $email, $password, $role);
        Auth::loginUser($id);
        $this->audit($id, 'auth.registered', 'user', $id, ['role' => $role]);

        if ($role === 'monitor') {
            (new MonitorModel())->ensureInvite($id);
        }

        $this->json(['ok' => true, 'message' => 'Akun berhasil dibuat.', 'user' => Auth::currentUser(true)], 201);
    }

    public function login(): void
    {
        $d = $this->body();
        $email = strtolower(trim((string)($d['email'] ?? '')));
        $password = (string)($d['password'] ?? '');
        // Pembatasan sisi server: tidak bisa di-bypass dengan menghapus cookie session.
        $ip = RateLimiter::clientIp();
        $emailKey = strtolower($email);
        if (!RateLimiter::hit('login:ip:' . $ip, 20, 600)
            || ($emailKey !== '' && !RateLimiter::hit('login:email:' . $emailKey, 8, 600))) {
            $this->fail('Terlalu banyak percobaan login. Coba lagi dalam 10 menit.', 429);
        }

        $attempts = (int)($_SESSION['login_attempts'] ?? 0);
        $attemptAt = (int)($_SESSION['login_attempt_at'] ?? 0);

        if (time() - $attemptAt > 600) {
            $attempts = 0;
        }
        if ($attempts >= 8) {
            $this->fail('Terlalu banyak percobaan login. Coba lagi dalam 10 menit.', 429);
        }

        $users = new UserModel();
        $user = $users->findByEmailForAuth($email);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $_SESSION['login_attempts'] = $attempts + 1;
            $_SESSION['login_attempt_at'] = time();
            $this->audit($user ? (int)$user['id'] : null, 'auth.login_failed', 'user', $user ? (int)$user['id'] : null, ['email' => $email]);
            $this->fail('Email atau password tidak sesuai.', 401);
        }

        if ($user['status'] === 'suspended' && $user['locked_until'] && strtotime((string)$user['locked_until']) > time()) {
            $this->fail('Akun ditangguhkan sampai ' . date('d/m/Y H:i', strtotime((string)$user['locked_until'])) . '.', 403);
        }

        $userId = (int)$user['id'];
        $users->recordLogin($userId);
        Auth::loginUser($userId);
        Auth::rotateCsrf();
        $this->audit($userId, 'auth.login', 'user', $userId);

        if ($user['role'] === 'monitor') {
            (new MonitorModel())->ensureInvite($userId);
        }

        $this->json(['ok' => true, 'message' => 'Login berhasil.', 'user' => Auth::currentUser(true)]);
    }

    public function logout(): void
    {
        Auth::logoutUser();
        $this->json(['ok' => true, 'message' => 'Anda sudah keluar.']);
    }

    public function updateProfile(): void
    {
        $me = $this->requireAuth();
        $d = $this->body();
        $name = trim((string)($d['name'] ?? ''));
        if (Validation::textLength($name) < 2 || Validation::textLength($name) > 120) {
            $this->fail('Nama harus terdiri dari 2–120 karakter.');
        }
        (new UserModel())->updateName((int)$me['id'], $name);
        $this->audit((int)$me['id'], 'profile.updated', 'user', (int)$me['id']);
        $this->json(['ok' => true, 'message' => 'Nama profil diperbarui.']);
    }

    public function forgotPassword(): void
    {
        $d = $this->body();
        $email = strtolower(trim((string)($d['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->fail('Format alamat email tidak valid.');
        }
        if (!RateLimiter::hit('forgot:ip:' . RateLimiter::clientIp(), 5, 900)
            || !RateLimiter::hit('forgot:email:' . $email, 3, 900)) {
            $this->fail('Terlalu banyak permintaan kode. Coba lagi dalam 15 menit.', 429);
        }

        // Selalu balas sama agar endpoint tidak menjadi oracle keberadaan akun.
        $generic = 'Jika email terdaftar dan aktif, kode verifikasi telah dikirim. Silakan cek kotak masuk atau folder spam Anda.';
        $user = (new UserModel())->findByEmailBasic($email);
        if ($user && ($user['status'] ?? '') === 'active') {
            $code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
            $_SESSION['reset_pwd'] = [
                'email' => $email,
                'code_hash' => hash('sha256', $code),
                'expires' => time() + 900,
                'attempts' => 0,
                'locked_until' => 0,
            ];

            $subject = 'Kode Reset Password CashFlash: ' . $code;
            $safeName = htmlspecialchars((string)($user['name'] ?? 'Pengguna'), ENT_QUOTES, 'UTF-8');
            $body = "
                <div style=\"font-family: Arial, sans-serif; max-width: 480px; margin: 0 auto; padding: 24px; border: 1px solid #e2e8f0; border-radius: 10px; background: #ffffff;\">
                    <h2 style=\"color: #2b7410; margin-top: 0;\">Reset Password CashFlash</h2>
                    <p>Halo <strong>{$safeName}</strong>,</p>
                    <p>Kami menerima permintaan untuk menyetel ulang kata sandi akun CashFlash Anda. Masukkan kode berikut pada formulir verifikasi:</p>
                    <div style=\"text-align: center; margin: 24px 0;\">
                        <span style=\"display: inline-block; font-size: 32px; font-weight: bold; letter-spacing: 6px; color: #1e293b; background: #f8fafc; padding: 12px 24px; border-radius: 8px; border: 1px dashed #cbd5e1;\">{$code}</span>
                    </div>
                    <p style=\"color: #64748b; font-size: 13px;\">Kode verifikasi ini hanya berlaku selama <strong>15 menit</strong>. Jangan berikan kode ini kepada pihak manapun.</p>
                </div>
            ";
            try {
                MailerService::send($email, $subject, $body, $this->config);
                $this->audit((int)$user['id'], 'auth.forgot_password_requested', 'user', (int)$user['id'], ['email' => $email]);
            } catch (Throwable $e) {
                // Detail error hanya masuk log; OTP tidak pernah dikembalikan ke klien.
                error_log('MailerService error: ' . $e->getMessage());
                unset($_SESSION['reset_pwd']);
                $this->fail('Gagal mengirim email verifikasi. Silakan coba beberapa saat lagi.', 503);
            }
        }

        $this->json(['ok' => true, 'message' => $generic]);
    }

    public function resetPassword(): void
    {
        $d = $this->body();
        $email = strtolower(trim((string)($d['email'] ?? '')));
        $code = trim((string)($d['code'] ?? ''));
        $password = (string)($d['password'] ?? '');

        if (!RateLimiter::hit('reset:ip:' . RateLimiter::clientIp(), 20, 900)
            || !RateLimiter::hit('reset:email:' . $email, 10, 900)) {
            $this->fail('Terlalu banyak percobaan verifikasi. Coba lagi dalam 15 menit.', 429);
        }

        $sessionReset = $_SESSION['reset_pwd'] ?? null;
        if (!$sessionReset || !is_array($sessionReset)) {
            $this->fail('Sesi reset tidak ditemukan. Silakan minta kode verifikasi baru.', 400);
        }
        if (time() > (int)($sessionReset['expires'] ?? 0)) {
            unset($_SESSION['reset_pwd']);
            $this->fail('Kode verifikasi telah kedaluwarsa. Silakan minta kode baru.', 400);
        }
        if (time() < (int)($sessionReset['locked_until'] ?? 0)) {
            $this->fail('Terlalu banyak kode salah. Silakan minta kode verifikasi baru.', 429);
        }
        if ($email !== ($sessionReset['email'] ?? '')) {
            $this->fail('Email tidak sesuai dengan permohonan kode verifikasi.', 400);
        }

        $expected = (string)($sessionReset['code_hash'] ?? hash('sha256', (string)($sessionReset['code'] ?? '')));
        if ($code === '' || !hash_equals($expected, hash('sha256', $code))) {
            $attempts = (int)($sessionReset['attempts'] ?? 0) + 1;
            $_SESSION['reset_pwd']['attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['reset_pwd']['locked_until'] = time() + 900;
            }
            $this->fail('Kode verifikasi salah.', 422);
        }
        if (strlen($password) < 10) {
            $this->fail('Password baru minimal 10 karakter.', 422);
        }

        // Akun yang sedang ditangguhkan tidak boleh menyetel ulang kata sandi.
        $current = (new UserModel())->findByEmailBasic($email);
        if (!$current || ($current['status'] ?? '') !== 'active') {
            unset($_SESSION['reset_pwd']);
            $this->fail('Akun tidak aktif. Hubungi administrator.', 403);
        }

        $userId = (new UserModel())->updatePasswordByEmail($email, $password);
        unset($_SESSION['reset_pwd']);
        Auth::rotateCsrf();
        if ($userId > 0) {
            $this->audit($userId, 'auth.password_reset_success', 'user', $userId);
        }

        $this->json(['ok' => true, 'message' => 'Kata sandi berhasil diperbarui. Silakan login dengan kata sandi baru.']);
    }
}
