<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Service pengiriman email SMTP Gmail sederhana tanpa dependensi eksternal.
 * Terhubung dengan: config/app.php, api/auth.php.
 */
final class MailerService
{
    /**
     * Kirim email HTML via SMTP (mendukung Gmail port 465 SSL & 587 TLS).
     */
    public static function send(string $to, string $subject, string $htmlBody, array $config): bool
    {
        $smtp = $config['smtp'] ?? [];
        $host = (string)($smtp['host'] ?? 'smtp.gmail.com');
        $port = (int)($smtp['port'] ?? 465);
        $user = trim((string)($smtp['user'] ?? ''));
        $pass = str_replace(' ', '', (string)($smtp['pass'] ?? ''));
        $fromName = (string)($smtp['from_name'] ?? ($config['name'] ?? 'CashFlash'));

        if ($user === '' || $pass === '') {
            throw new RuntimeException('SMTP_USER atau SMTP_PASS belum diisi di file .env.');
        }

        // Nama domain untuk EHLO: lebih diterima SMTP daripada "localhost" generik.
        $ehloHost = 'localhost';
        $parsedUrl = parse_url((string)($config['url'] ?? ''), PHP_URL_HOST);
        if (is_string($parsedUrl) && $parsedUrl !== '') {
            $ehloHost = $parsedUrl;
        }

        // Verifikasi sertifikat TLS tetap aktif agar koneksi tidak rentan MITM.
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);

        $isTls = ($port === 587);
        $prefix = $isTls ? 'tcp://' : 'ssl://';
        $socket = @stream_socket_client($prefix . $host . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
        if (!$socket) {
            throw new RuntimeException("Koneksi ke {$host}:{$port} gagal ({$errno}): {$errstr}");
        }

        stream_set_timeout($socket, 12);

        $read = static function () use ($socket): string {
            $data = '';
            while (!feof($socket)) {
                $line = fgets($socket, 515);
                if ($line === false) {
                    break;
                }
                $data .= $line;
                if (preg_match('/^\d{3}\s/', $line)) {
                    break;
                }
            }
            return $data;
        };

        $write = static function (string $cmd) use ($socket): void {
            fwrite($socket, $cmd . "\r\n");
        };

        $expect = static function (string $code, string $step) use ($read, $socket): string {
            $resp = $read();
            if (!str_starts_with($resp, $code)) {
                fclose($socket);
                throw new RuntimeException("SMTP {$step} gagal. Respon: " . trim($resp));
            }
            return $resp;
        };

        $expect('220', 'Sambungan Awal');

        $write("EHLO " . $ehloHost);
        $expect('250', 'EHLO');

        if ($isTls) {
            $write("STARTTLS");
            $expect('220', 'STARTTLS');
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($socket);
                throw new RuntimeException('Gagal mengaktifkan TLS pada socket koneksi.');
            }
            $write("EHLO " . $ehloHost);
            $expect('250', 'EHLO setelah TLS');
        }

        $write("AUTH LOGIN");
        $expect('334', 'Inisiasi AUTH');

        $write(base64_encode($user));
        $expect('334', 'Pengiriman Username');

        $write(base64_encode($pass));
        $expect('235', 'Autentikasi Sandi (Gunakan Gmail App Password 16 karakter)');

        $write("MAIL FROM:<{$user}>");
        $expect('250', 'MAIL FROM');

        $write("RCPT TO:<{$to}>");
        $expect('250', 'RCPT TO');

        $write("DATA");
        $expect('354', 'DATA');

        $headers = [
            "From: =?UTF-8?B?" . base64_encode($fromName) . "?= <{$user}>",
            "To: <{$to}>",
            "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=",
            "Date: " . date(DATE_RFC2822),
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: 8bit",
        ];

        $payload = implode("\r\n", $headers) . "\r\n\r\n" . $htmlBody . "\r\n.\r\n";
        fwrite($socket, $payload);
        $expect('250', 'Kirim Konten Email');

        $write("QUIT");
        fclose($socket);

        return true;
    }
}
