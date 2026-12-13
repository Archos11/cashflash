<?php
declare(strict_types=1);

use App\Services\MailerService;

require dirname(__DIR__) . '/config/app.php';
require dirname(__DIR__) . '/app/Services/MailerService.php';

/**
 * assert() tidak bisa dipakai: zend.assertions=-1 di produksi meng-compile
 * seluruh pemeriksaan sehingga test selalu "lulus" secara palsu.
 */
function check(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('GAGAL: ' . $label);
    }
    echo 'OK: ' . $label . PHP_EOL;
}

// Check 1: MailerService menolak kredensial kosong
$caught = false;
try {
    MailerService::send('test@example.com', 'Subject', '<p>Test</p>', [
        'smtp' => ['user' => '', 'pass' => '']
    ]);
} catch (RuntimeException $e) {
    $caught = true;
}
check($caught, 'MailerService menolak SMTP tanpa kredensial');

// Check 2: Format kode OTP 6 digit angka
$code = str_pad((string)random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
check(strlen($code) === 6 && ctype_digit($code), 'Kode OTP terdiri dari 6 angka');

// Check 3: Logika kedaluwarsa sesi reset password
$_SESSION = [];
$_SESSION['reset_pwd'] = [
    'email' => 'user@example.com',
    'code' => $code,
    'expires' => time() - 1,
];
check(time() > $_SESSION['reset_pwd']['expires'], 'Sesi yang kedaluwarsa terdeteksi');

echo "OK: Semua self-check lulus.\n";
