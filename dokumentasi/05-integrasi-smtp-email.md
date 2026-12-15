# 05 — Integrasi SMTP Email

Email di CashFlash dipakai untuk **satu tujuan saja**: mengirim kode verifikasi (OTP) saat pengguna lupa kata sandi. Tidak ada newsletter, notifikasi transaksi, atau email pemasaran.

Implementasinya sengaja dibuat tanpa library: `app/Services/MailerService.php` berbicara langsung dengan server SMTP memakai socket PHP.

---

## 1. Peta file

| File | Fungsi |
|---|---|
| `config/app.php` (bagian `smtp`) | Host, port, user, password, nama pengirim. |
| `app/Services/MailerService.php` | Handshake SMTP dan pengiriman email HTML. |
| `app/Controllers/AuthController.php` | `forgotPassword()` dan `resetPassword()`. |
| `public/api.php` | Action `auth.forgot_password`, `auth.reset_password`. |
| `public/assets/js/auth.js` | Form lupa password dan verifikasi kode. |
| `tests/test_reset_flow.php` | Self-check aturan MailerService & OTP. |

### Konfigurasi

| Variabel | Default | Arti |
|---|---|---|
| `SMTP_HOST` | `smtp.gmail.com` | Server SMTP. |
| `SMTP_PORT` | `465` | `465` = SSL langsung; `587` = STARTTLS. |
| `SMTP_USER` | kosong | Alamat email pengirim (sekaligus username SMTP). |
| `SMTP_PASS` | kosong | App Password Gmail (16 karakter, spasi dihapus otomatis). |
| `SMTP_FROM_NAME` | `CashFlash` | Nama tampilan pengirim. |

Jika `SMTP_USER` atau `SMTP_PASS` kosong, `MailerService::send()` langsung melempar `RuntimeException` sebelum membuka koneksi.

---

## 2. Alur reset password

```text
Pengguna klik "Lupa password"
        │
        ▼
POST auth.forgot_password { email }
        │
        ├─ validasi format email
        ├─ rate limit: 5 permintaan/IP/15 menit, 3 permintaan/email/15 menit
        ├─ cari user aktif (tanpa membocorkan keberadaan akun)
        ├─ buat kode 6 digit acak
        ├─ simpan hash SHA-256 + email + expiry + attempts di session
        ├─ kirim email HTML berisi kode
        └─ balas pesan generik (sama untuk email terdaftar maupun tidak)
        │
        ▼
Pengguna memasukkan kode + password baru
        │
        ▼
POST auth.reset_password { email, code, password }
        ├─ rate limit: 20 percobaan/IP/15 menit, 10/email/15 menit
        ├─ cek session reset ada
        ├─ cek belum kedaluwarsa (15 menit)
        ├─ cek tidak sedang terkunci
        ├─ cek email sama dengan permohonan
        ├─ bandingkan hash kode (hash_equals)
        │     └─ salah → attempts++, 5 kali salah → kunci 15 menit
        ├─ password baru minimal 10 karakter
        ├─ pastikan akun masih aktif
        ├─ update password (password_hash)
        ├─ hapus session reset
        └─ balas sukses
```

### Detail keamanan

- Kode **tidak disimpan dalam bentuk asli**; yang disimpan `hash('sha256', $code)`.
- Perbandingan memakai `hash_equals()` untuk menghindari timing attack.
- Kode berlaku **15 menit**.
- Setelah **5 kode salah**, verifikasi dikunci **15 menit**.
- Respons permintaan selalu generik: "Jika email terdaftar dan aktif, kode verifikasi telah dikirim." Ini mencegah orang menebak email mana yang terdaftar.
- Jika pengiriman email gagal, session reset dihapus dan API membalas `503` dengan pesan agar mencoba lagi. Detail error hanya masuk log server.
- Password baru minimal **10 karakter**. Aturan ini berbeda dari password pembuatan akun/admin yang bisa lebih ketat; ikuti validasi yang berlaku di form masing-masing.

---

## 3. Handshake SMTP langkah demi langkah

`MailerService::send()` melakukan percakapan berikut:

| Langkah | Perintah klien | Respons yang diharapkan | Arti |
|---|---|---|---|
| 1 | — | `220` | Server siap. |
| 2 | `EHLO <host>` | `250` | Perkenalan; host diambil dari `APP_URL`, fallback `localhost`. |
| 3a | `STARTTLS` (hanya port 587) | `220` | Mulai enkripsi. |
| 3b | `EHLO <host>` lagi | `250` | Perkenalan ulang setelah TLS. |
| 4 | `AUTH LOGIN` | `334` | Mulai autentikasi. |
| 5 | base64(username) | `334` | Kirim email. |
| 6 | base64(password) | `235` | Autentikasi berhasil. |
| 7 | `MAIL FROM:<user>` | `250` | Pengirim diterima. |
| 8 | `RCPT TO:<tujuan>` | `250` | Penerima diterima. |
| 9 | `DATA` | `354` | Siap menerima isi email. |
| 10 | header + HTML + `.` | `250` | Email diterima. |
| 11 | `QUIT` | — | Tutup koneksi. |

### Port 465 vs 587

```php
$isTls = ($port === 587);
$prefix = $isTls ? 'tcp://' : 'ssl://';
```

- **Port 587:** koneksi dibuka sebagai TCP biasa, lalu dinaikkan ke TLS dengan `STARTTLS`.
- **Port 465:** koneksi langsung dibungkus SSL (`ssl://`).
- **Port lain:** kode saat ini juga memakai `ssl://`. Jadi port 25 (yang biasanya plaintext + STARTTLS) tidak didukung tanpa perubahan kode. Gunakan 465 atau 587.

### Verifikasi sertifikat

Stream context memakai:

```php
'ssl' => [
    'verify_peer' => true,
    'verify_peer_name' => true,
    'allow_self_signed' => false,
]
```

Ini mencegah serangan *man-in-the-middle*. Jangan mematikan verifikasi untuk "mempercepat" koneksi.

### Format email

- `From` dan `Subject` di-encode base64 UTF-8 agar karakter Indonesia tampil benar.
- `Content-Type: text/html; charset=UTF-8`.
- `Content-Transfer-Encoding: 8bit`.
- `Date` memakai RFC 2822.
- Isi email adalah HTML sederhana dengan kode OTP besar dan keterangan berlaku 15 menit.

---

## 4. Gmail App Password

Gmail biasa tidak mengizinkan login SMTP dengan password akun. Yang diperlukan adalah **App Password**:

1. Aktifkan **2-Step Verification** pada akun Google.
2. Buka **Google Account → Security → App passwords**.
3. Buat password untuk "Mail" / "Other (CashFlash)".
4. Salin 16 karakter yang muncul.
5. Isi `.env`:

```env
SMTP_HOST=smtp.gmail.com
SMTP_PORT=465
SMTP_USER=email-anda@gmail.com
SMTP_PASS=xxxx xxxx xxxx xxxx
SMTP_FROM_NAME=CashFlash
```

Spasi pada App Password tidak masalah karena kode menghapusnya:

```php
$pass = str_replace(' ', '', (string)($smtp['pass'] ?? ''));
```

Jangan memakai password login Gmail biasa. Jika akun memakai kebijakan organisasi (Workspace), App Password bisa dinonaktifkan admin; gunakan relay SMTP resmi organisasi.

---

## 5. Endpoint

| Action | Method | Body | Hasil |
|---|---|---|---|
| `auth.forgot_password` | POST | `email` | `{"ok":true,"message":"Jika email terdaftar..."}` |
| `auth.reset_password` | POST | `email`, `code`, `password` | `{"ok":true,"message":"Kata sandi berhasil diperbarui. Silakan login dengan kata sandi baru."}` |

Keduanya tetap memerlukan header `X-CSRF-Token` karena bukan GET. Pengguna yang belum login tetap bisa mengakses halaman login dan meminta reset.

Contoh request:

```http
POST /api.php?action=auth.forgot_password HTTP/1.1
Content-Type: application/json
X-CSRF-Token: <token>

{ "email": "pengguna@example.com" }
```

---

## 6. Pengujian

### Self-check tanpa mengirim email

```bash
php tests/test_reset_flow.php
```

File ini memeriksa:

- `MailerService` menolak kredensial kosong.
- Format OTP 6 digit angka.
- Aturan kedaluwarsa session.

### Uji pengiriman nyata

1. Isi `SMTP_USER` dan `SMTP_PASS` dengan App Password.
2. Jalankan server lokal.
3. Buka halaman login → **Lupa password**.
4. Masukkan email akun yang aktif.
5. Cek inbox/spam.
6. Masukkan kode dan password baru minimal 10 karakter.
7. Login dengan password baru.

### Uji error

- Kosongkan `SMTP_PASS` → harus muncul pesan "Gagal mengirim email verifikasi" (503), bukan stack trace.
- Gunakan port salah → log berisi detail koneksi, pengguna tetap mendapat pesan umum.
- Masukkan kode salah 5 kali → permintaan berikutnya ditolak selama 15 menit.

---

## 7. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `SMTP_USER atau SMTP_PASS belum diisi` | `.env` kosong | Isi kredensial dan restart PHP. |
| `Koneksi ke smtp.gmail.com:465 gagal` | Port diblokir hosting/firewall | Coba 587; pastikan koneksi keluar diizinkan. |
| `AUTH LOGIN ... 535` | Password biasa, bukan App Password; 2FA belum aktif | Buat App Password baru. |
| `AUTH ... 534` | Google meminta verifikasi tambahan | Login lewat browser, selesaikan verifikasi, buat App Password. |
| Email masuk spam | Pengirim Gmail + konten OTP | Tandai bukan spam; untuk produksi gunakan domain + SPF/DKIM sendiri. |
| `SMTP DATA gagal` | Isi email mengandung baris `.` tunggal atau server menolak | Periksa isi HTML; gunakan relay yang mendukung. |
| Kode selalu "kedaluwarsa" | Session cookie tidak tersimpan / waktu server salah | Pastikan HTTPS + `APP_URL` benar; cek zona waktu server. |
| Kode benar tetapi ditolak | Email berbeda huruf besar/kecil atau session reset sudah diganti | Kirim ulang kode; pastikan email sama. |
| Reset berhasil tetapi login gagal | Password < 10 karakter atau akun ditangguhkan | Gunakan password valid; cek status akun. |
| Email tidak sampai | Server SMTP lambat / masuk spam | Cek log, tunggu, cek folder spam. |

---

## 8. Batasan

- Hanya satu email per permintaan; tidak ada antrean/retry otomatis.
- Tidak ada template eksternal; HTML ditulis di controller.
- Tidak ada tracking pembukaan email.
- Tidak ada dukungan attachment.
- Pengiriman berjalan sinkron di request PHP. Jika SMTP lambat, request reset password ikut lambat (timeout socket 12 detik).
- Untuk volume besar, gunakan layanan email transaksional (SendGrid, Mailgun, SES) dan sesuaikan `MailerService`.

---

Lanjutkan ke [06 — Cara Kerja MCP](06-mcp-cara-kerja.md).
