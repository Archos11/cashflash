<?php
declare(strict_types=1);

/**
 * Script CLI untuk membuat akun Administrator pertama.
 * Fungsi: Membuat user admin baru via terminal dengan nama, email, dan password yang divalidasi.
 * Terhubung dengan: app/bootstrap.php (koneksi DB dan hashing password).
 */

require dirname(__DIR__) . '/app/bootstrap.php';

// Pastikan hanya bisa dijalankan melalui terminal CLI
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

// Baca argumen nama, email, dan password dari terminal
$name = trim($argv[1] ?? 'Administrator');
$email = strtolower(trim($argv[2] ?? ''));
$password = $argv[3] ?? '';

// Validasi format email dan panjang password
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Usage: php bin/create-admin.php \"Nama Admin\" admin@example.com \"PasswordMinimal12\"\n");
    exit(1);
}

// Simpan user administrator baru ke database
$stmt = db()->prepare("INSERT INTO pengguna (nama, email, kata_sandi_hash, peran) VALUES (:name, :email, :hash, 'admin') RETURNING id_pengguna");
$stmt->execute(['name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT)]);
echo "Admin berhasil dibuat dengan ID " . $stmt->fetchColumn() . PHP_EOL;
