# 08 — Deployment & Operasional

Dokumen ini menjelaskan cara memasang, memperbarui, mem-backup, dan merawat CashFlash di server nyata. Isinya disinkronkan dari README deployment lama dan disesuaikan dengan kode saat ini.

Semua path relatif terhadap root proyek.

---

## 1. Persyaratan server

| Kebutuhan | Keterangan |
|---|---|
| PHP | 8.2+ (disarankan 8.3+). |
| Ekstensi PHP | `pdo`, `pdo_pgsql`, `fileinfo`, `openssl`, `json`, `session`, `simplexml`/`libxml`, `curl` (disarankan). `bcmath` untuk konversi saldo ETH/SUI on-chain. |
| PostgreSQL | 14+. |
| Web server | Apache dengan `mod_rewrite`, `mod_headers`, `mod_authz_core`, `AllowOverride All`; atau Nginx + PHP-FPM; atau PHP built-in server untuk pengembangan. |
| HTTPS | Wajib untuk connector MCP cloud (Claude.ai, ChatGPT Web, Gemini) dan sangat disarankan untuk semua produksi. |
| Ruang tulis | `storage/private/evidence/`, `storage/private/cache/crypto/`, `storage/private/cache/yahoo/`, `storage/private/mcp/` (bila memakai bridge OAuth). |

Aplikasi **tidak memerlukan** Composer, Node.js, `node_modules`, atau build step. Semua dependensi PHP ditulis sendiri.

---

## 2. Konfigurasi environment produksi

Salin `.env.example` menjadi `.env`, lalu isi minimal:

```env
APP_NAME=CashFlash
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domain-anda.com
APP_TIMEZONE=Asia/Jakarta

DB_HOST=...
DB_PORT=5432
DB_NAME=cashflash
DB_USER=...
DB_PASSWORD=...
DB_SSLMODE=verify-full
# DB_SSLROOTCERT=system   # libpq 17+ dengan CA sistem

MCP_ENABLED=true
MCP_BASE_URL=https://domain-anda.com/mcp
MCP_ISSUER_URL=https://domain-anda.com
```

Aturan penting:

- `APP_URL` harus memakai skema dan domain final. Cookie `Secure` mengikuti deteksi HTTPS, termasuk di balik reverse proxy (`X-Forwarded-Proto`).
- `MCP_BASE_URL` adalah *audience* token OAuth. Nilainya harus **persis sama** dengan URL yang didaftarkan klien: skema, host, port, dan path. `localhost` dan `127.0.0.1` adalah dua resource berbeda.
- `MCP_ISSUER_URL` dipakai di metadata OAuth dan header `WWW-Authenticate`. Harus origin HTTPS yang sama.
- Jangan pernah meng-commit `.env`. File itu sudah dikecualikan `.gitignore`.
- Untuk database cloud, jangan mematikan verifikasi sertifikat. Gunakan `DB_SSLMODE=verify-full` dan CA yang benar.

### Variabel opsional yang sering dipakai

| Variabel | Fungsi |
|---|---|
| `GEMINI_API_KEY`, `GEMINI_MODEL` | Asisten AI. |
| `COINGECKO_API_KEY`, `COINGECKO_BASE_URL` | Harga kripto. |
| `YAHOO_*` | Harga saham & berita. |
| `USD_IDR_RATE` | Kurs server untuk transaksi kripto. |
| `SMTP_*` | Email OTP reset password. |
| `UPLOAD_MAX_BYTES` | Batas upload bukti. |
| `SESSION_LIFETIME` | Umur session web (detik). |
| `MCP_ACCESS_TOKEN_TTL`, `MCP_REFRESH_TOKEN_TTL` | Umur token OAuth. |
| `MCP_ALLOWED_ORIGINS` | Origin browser tambahan yang diizinkan memanggil MCP. |

---

## 3. Menjalankan lokal

### 3.1 Tanpa Docker

```bash
cp .env.example .env          # Windows: copy .env.example .env
# isi DB_* dan kunci API

psql -U postgres -d cashflash -f database/schema.sql
php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
php -S 127.0.0.1:8000 -t public public/router.php
```

Buka `http://127.0.0.1:8000`.

Mengapa memakai `public/router.php`? PHP built-in server tidak membaca `.htaccess`. `router.php` mengarahkan `/mcp`, `/mcp-tokens`, `/oauth/*`, dan `/.well-known/*` ke file yang benar. Tanpa router, URL bersih akan 404.

### 3.2 Alternatif: `php -S` tanpa router

```bash
php -S 127.0.0.1:8000 -t public
```

Aplikasi tetap bisa dipakai lewat `mcp.php`, `oauth/token.php`, dan seterusnya, tetapi URL bersih MCP/OAuth tidak berfungsi. Untuk pengujian connector, gunakan router.

### 3.3 Membuat admin pertama

```bash
php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
```

Jalankan sekali. Jangan menyimpan password di skrip atau repositori.

---

## 4. Docker

`docker-compose.yml` menyediakan Apache + PHP 8.3 dan PostgreSQL 16.

```bash
docker compose up -d --build
docker compose exec app php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
```

Buka `http://localhost:8000`. Ubah port host lewat `APP_PORT`; port internal container tetap `3000`.

Catatan:

- Skema `database/schema.sql` diimpor otomatis hanya saat volume database **pertama kali** dibuat.
- `DB_*` di `.env` diabaikan di dalam container karena Compose memakai service `db`.
- Kode di-bind mount, jadi perubahan file langsung terlihat. `storage/private` memakai volume tersendiri agar izin tulis tetap benar.
- `APP_DEBUG` default `false` di Compose. Untuk development set `true` sebelum `docker compose up`.
- Data PostgreSQL ada di named volume `pgdata`; `docker compose down` tidak menghapusnya. `-v` menghapusnya.
- Log: `docker compose logs -f app`. Masuk container: `docker compose exec app bash`.

### Migrasi volume lama `kasflow` → `cashflash`

Jika `pgdata` berasal dari versi sebelum rebranding:

```bash
docker compose up -d db
docker compose exec db psql -U postgres <<'SQL'
SELECT pg_terminate_backend(pid) FROM pg_stat_activity
  WHERE datname = 'kasflow' AND pid <> pg_backend_pid();
ALTER DATABASE kasflow RENAME TO cashflash;
ALTER USER kasflow RENAME TO cashflash;
SQL
docker compose down && docker compose up -d --build
```

Nama volume mengikuti nama folder proyek. Jika folder di-rename, Compose membuat volume baru yang kosong. Pilih salah satu: jalankan dengan `docker compose -p <nama-lama>`, set `COMPOSE_PROJECT_NAME` di `.env`, atau pindahkan data secara sadar dengan `docker run --rm -v ...`.

---

## 5. Shared hosting / cPanel

1. Unggah seluruh proyek ke `public_html` atau subfolder domain.
2. `index.php` di root mengalihkan pengunjung ke `public/` memakai URL absolut, sehingga tetap benar di domain utama maupun subfolder.
3. Pastikan `AllowOverride All` aktif. `.htaccess` root memblokir akses ke `.env`, `app/`, `bin/`, `config/`, `database/`, `storage/`, `tests/`, dan `dokumentasi/`.
4. Buat database PostgreSQL lewat cPanel, lalu impor `database/schema.sql`.
5. Salin `.env.example` menjadi `.env`, isi kredensial dan `APP_URL=https://domain-anda.com`, `APP_ENV=production`, `APP_DEBUG=false`.
6. Beri izin tulis `storage/private/` (chmod 770 atau 775 sesuai kebijakan host).
7. Jalankan migrasi MCP: `php bin/migrate-mcp.php` (lewat SSH/cron bila tersedia).
8. Buat admin pertama.

Jika DocumentRoot bisa diarahkan langsung ke `public/`, lakukan itu. Ini pilihan paling aman: kode, `.env`, database, dan storage berada di luar web root.

### Proteksi dokumentasi

Folder `dokumentasi/` berisi penjelasan internal dan tidak boleh diakses publik. Aturan di `.htaccess` root:

```apache
RewriteRule ^(?:app|bin|config|database|storage|tests|dokumentasi)(?:/|$) - [F,L,NC]
```

Dokumentasi tetap bisa dibaca dari file lokal atau repository. Jika situs memakai Nginx atau DocumentRoot langsung ke `public/`, aturan ini tidak berlaku; dokumentasi otomatis tidak berada di web root, jadi tetap aman.

---

## 6. VPS (Ubuntu/Debian)

Arahkan DocumentRoot ke `public/` — pilihan paling aman.

### 6.1 Apache

```apache
<VirtualHost *:80>
    ServerName domain-anda.com
    DocumentRoot /var/www/cashflash/public
    <Directory /var/www/cashflash/public>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/cashflash-error.log
    CustomLog ${APACHE_LOG_DIR}/cashflash-access.log combined
</VirtualHost>
```

Aktifkan modul:

```bash
sudo a2enmod rewrite headers
sudo systemctl reload apache2
```

### 6.2 Nginx + PHP-FPM

```nginx
server {
    listen 80;
    server_name domain-anda.com;
    root /var/www/cashflash/public;
    index index.php;

    location / { try_files $uri $uri/ /index.php?$query_string; }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\. { deny all; }
}
```

Nginx tidak membaca `.htaccess`, jadi tambahkan rewrite URL bersih MCP/OAuth:

```nginx
location = /mcp { rewrite ^ /mcp.php last; }
location = /mcp-tokens { rewrite ^ /mcp-tokens.php last; }
location = /.well-known/oauth-authorization-server { rewrite ^ /oauth/metadata.php last; }
location ~ ^/\.well-known/oauth-protected-resource { rewrite ^ /oauth/metadata.php last; }
location ~ ^/oauth/(authorize|token|register|revoke|metadata)$ { rewrite ^ /oauth/$1.php last; }
```

### 6.3 Izin dan HTTPS

```bash
sudo chown -R www-data:www-data /var/www/cashflash/storage
sudo chmod -R 770 /var/www/cashflash/storage
```

Pasang sertifikat (mis. Certbot), lalu set `APP_URL`, `MCP_BASE_URL`, dan `MCP_ISSUER_URL` ke `https://domain-anda.com`. Cookie session otomatis memakai `Secure` bila HTTPS terdeteksi.

---

## 7. Cloud PaaS (Railway / Render / Heroku / Fly.io)

1. Tambahkan PostgreSQL dan impor `database/schema.sql`.
2. Isi environment di dashboard: `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, `DB_*`, serta kunci API.
3. Gunakan TLS database yang terverifikasi: `DB_SSLMODE=verify-full` + `DB_SSLROOTCERT=system` (libpq 17+) atau CA bundle provider.
4. Start command:

```bash
php -S 0.0.0.0:$PORT -t public public/router.php
```

Gunakan `$PORT` persis dari platform. Built-in server PHP single-threaded; memadai untuk trafik ringan. Untuk trafik tinggi, gunakan PHP-FPM + Nginx atau Dockerfile yang tersedia.

5. Health check: `/health.php`. Endpoint ini selalu membalas `200` JSON tanpa bergantung pada database.
6. **Filesystem PaaS umumnya ephemeral.** Bukti struk dan cache di `storage/private/` hilang saat container restart. Pasang volume persisten bila fitur upload bukti dipakai.
7. Jalankan `php bin/migrate-mcp.php` sekali lewat job/release command atau shell platform.

---

## 8. Database: migrasi, backup, restore

### 8.1 Skema dan migrasi

| File | Isi |
|---|---|
| `database/schema.sql` | Skema lengkap untuk instalasi baru. |
| `database/migrations/001_mcp.sql` | Lima tabel MCP (`mcp_oauth_clients`, `mcp_oauth_codes`, `mcp_oauth_tokens`, `mcp_personal_tokens`, `mcp_sessions`). |
| `database/migrations/002_integrity.sql` | Batasan integritas tambahan. |
| `database/migrations/003_savings_wallet_flow.sql` | Alur tabungan & wallet. |
| `database/migrations/004_mcp_resource_canonical.sql` | Menyamakan audience token OAuth ke URL kanonik `/mcp`. |

Semua migrasi idempoten (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN IF NOT EXISTS`). Jalankan:

```bash
php bin/migrate-mcp.php
```

Perintah ini menjalankan seluruh file migrasi berurutan dan aman diulang.

### 8.2 Backup

```bash
pg_dump -U <user> -h <host> -d cashflash -Fc -f cashflash-$(date +%Y%m%d).dump
```

Simpan juga:

- `storage/private/evidence/` (bukti struk; bersifat privat),
- `.env` secara terenkripsi (jangan di repository),
- konfigurasi web server.

Jangan mem-backup token mentah karena token hanya disimpan sebagai hash dan tidak bisa dipulihkan. Jika pengguna kehilangan token, buat token baru.

### 8.3 Restore

```bash
pg_restore -U <user> -h <host> -d cashflash --clean --if-exists cashflash-YYYYMMDD.dump
```

Setelah restore, jalankan `php bin/migrate-mcp.php` untuk memastikan migrasi terbaru diterapkan.

### 8.4 Catatan connection pooler

`app/Core/Database.php` memakai `ATTR_EMULATE_PREPARES => true` agar `BEGIN`/`COMMIT` tetap atomik di pooler (Neon `-pooler`, Supabase, PgBouncer). Jika muncul error `Foreign key violation ... id_pelaku` saat insert/update, pastikan file `Database.php` di server berisi pengaturan tersebut, lalu restart PHP. Alternatif: gunakan endpoint direct (tanpa `-pooler`).

---

## 9. Storage dan cache

| Path | Isi | Bisa dihapus? |
|---|---|---|
| `storage/private/evidence/` | Bukti struk laporan. | **Jangan** — data pengguna. |
| `storage/private/cache/crypto/prices.json` | Cache CoinGecko (60 detik). | Ya, dibuat ulang. |
| `storage/private/cache/yahoo/` | Cache harga & berita Yahoo (300 detik). | Ya, dibuat ulang. |
| `storage/private/mcp/` | Token bridge OAuth desktop. | Hanya jika ingin logout bridge. |

Hapus cache hanya bila data harga/berita terlihat macet:

```bash
rm -f storage/private/cache/crypto/prices.json
rm -f storage/private/cache/yahoo/*.json
```

Aplikasi membuat folder cache otomatis dengan izin `0770`. Jika gagal menulis cache, fitur tetap berjalan tetapi memanggil API eksternal setiap request.

---

## 10. MCP dan OAuth di produksi

### 10.1 Yang wajib benar

1. `MCP_ENABLED=true`.
2. `MCP_BASE_URL` = URL endpoint final, mis. `https://domain-anda.com/mcp`.
3. `MCP_ISSUER_URL` = origin final, mis. `https://domain-anda.com`.
4. `APP_URL` = origin final.
5. HTTPS publik port 443 dengan sertifikat valid.
6. Rewrite `/mcp`, `/oauth/*`, dan `/.well-known/*` aktif (Apache `.htaccess`, Nginx rules, atau `public/router.php`).
7. Migrasi MCP sudah dijalankan.

### 10.2 Verifikasi endpoint

```bash
# Harus 401 + WWW-Authenticate
curl -i https://domain-anda.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"ping"}'

# Metadata OAuth harus JSON
curl -s https://domain-anda.com/.well-known/oauth-protected-resource
curl -s https://domain-anda.com/.well-known/oauth-authorization-server
```

### 10.3 Personal Access Token

```bash
php bin/mcp-token.php create email@anda.com "Nama Klien" "finance:read finance:write" 365
php bin/mcp-token.php list email@anda.com
php bin/mcp-token.php revoke cfl_ab12cd34
```

Token mentah hanya tampil sekali. Satu token per klien agar bisa dicabut terpisah. Token disimpan sebagai hash SHA-256; kehilangan token berarti membuat token baru.

### 10.4 OAuth connector

- DCR aktif secara default (`MCP_DCR_ENABLED=true`).
- CIMD aktif secara default (`MCP_CIMD_ENABLED=true`); `client_id` berupa URL HTTPS dengan metadata JSON.
- PKCE `S256` wajib.
- Access token 1 jam, refresh token 30 hari dengan rotasi.
- Callback yang umum: `https://claude.ai/api/mcp/auth_callback` (hanya perlu didaftarkan manual bila memakai client OAuth sendiri).

Panduan per aplikasi: [panduan-konektor.md](panduan-konektor.md).

### 10.5 CORS

`Origin` yang diizinkan = `APP_URL` + `MCP_ALLOWED_ORIGINS`. Tambahkan origin browser hanya bila klien memanggil MCP langsung dari browser. Klien server-side dan stdio tidak memerlukan CORS. Origin asing yang mengirim header `Origin` akan mendapat `403`.

---

## 11. Checklist sebelum go-live

1. `php tests/verify_static.php` lolos di lingkungan produksi.
2. `.env` berisi `APP_NAME=CashFlash`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` final, dan TLS DB terverifikasi.
3. `.env` tidak ter-commit/ter-unggah; hanya `.env.example` di repository.
4. `https://domain-anda.com/health.php` mengembalikan `{"ok":true,...}`.
5. `/api.php?action=auth.csrf` merespons JSON; `/app.php` mengalihkan ke login saat belum masuk.
6. `https://domain-anda.com/.env` dan `/app/bootstrap.php` → `403 Forbidden`.
7. `/dokumentasi/README.md` → `403 Forbidden` (shared hosting dengan `.htaccess` root).
8. `storage/private/` dapat ditulis web server; upload bukti berhasil.
9. Admin pertama dibuat dan password disimpan aman.
10. Semua API key yang pernah bocor/ter-commit sudah dirotasi.
11. `php bin/migrate-mcp.php` berhasil.
12. `MCP_BASE_URL` dan `MCP_ISSUER_URL` memakai HTTPS yang sama dengan URL klien.
13. `/.well-known/oauth-authorization-server` dan `/.well-known/oauth-protected-resource` mengembalikan JSON.
14. `POST /mcp` tanpa Bearer → `401` + `WWW-Authenticate`.
15. Alur OAuth diuji dari connector, atau smoke test dengan PAT.
16. Backup database otomatis dan retensi bukti struk sudah diputuskan.
17. Log server tidak berisi token, password, atau isi `.env`.

---

## 12. Operasional rutin

### 12.1 Log

| Lokasi | Isi |
|---|---|
| Log PHP/Apache/Nginx | Error runtime, stack trace, request gagal. |
| `log_aktivitas` (database) | Audit aksi pengguna dan `mcp.tool_call`. |
| `docker compose logs -f app` | Log container aplikasi. |

Yang **tidak** boleh dicatat: token mentah, password, API key, isi audio AI, dan data sensitif lain.

### 12.2 Pemantauan

- Cek `/health.php` dari monitoring eksternal.
- Pantau ukuran `storage/private/evidence/` dan jumlah file cache.
- Pantau error 5xx di log.
- Pantau penggunaan API Gemini/CoinGecko/Yahoo. Jika sering kena limit, tambahkan kunci berbayar atau perpanjang cache.
- Cek masa berlaku PAT dan cabut token yang tidak dipakai.

### 12.3 Rotasi kredensial

| Kredensial | Cara rotasi |
|---|---|
| Password database | Ubah di PostgreSQL, perbarui `.env`, restart PHP. |
| `GEMINI_API_KEY` | Buat key baru di Google AI Studio, ganti `.env`, cabut key lama. |
| `COINGECKO_API_KEY` | Ganti di dashboard CoinGecko dan `.env`. |
| `SMTP_PASS` | Buat App Password baru di Google, ganti `.env`, hapus yang lama. |
| PAT | Buat token baru, ganti konfigurasi klien, cabut token lama. |
| OAuth token | Cabut lewat aplikasi connector atau `/oauth/revoke.php`; hapus baris token bila perlu. |

Setelah mengubah `.env`, restart PHP-FPM/Apache/container. PHP tidak membaca ulang environment otomatis pada setiap request di beberapa konfigurasi.

### 12.4 Membersihkan data lama

- Jangan menghapus `log_aktivitas` sembarangan; itu bukti audit.
- `draft_ai` berstatus `cancelled`/`confirmed` boleh diarsipkan sesuai kebijakan retensi.
- Token kedaluwarsa boleh dibersihkan, tetapi pastikan tidak ada klien aktif yang masih memakainya.
- Bukti struk hanya boleh dihapus setelah laporan terkait selesai dan sesuai persetujuan pemilik data.

---

## 13. Upgrade dan rollback

### 13.1 Upgrade

1. Backup database dan `storage/private/evidence/`.
2. Tarik kode baru.
3. Bandingkan `.env.example` dengan `.env`; tambahkan variabel baru bila ada.
4. Jalankan `php bin/migrate-mcp.php`.
5. Jalankan `php tests/verify_static.php`.
6. Bersihkan cache harga/berita bila formatnya berubah.
7. Uji login, dashboard, AI, dan MCP.
8. Jika memakai Docker: `docker compose up -d --build`.

### 13.2 Rollback

1. Hentikan aplikasi.
2. Kembalikan kode ke commit/tag sebelumnya.
3. Restore database dari backup **hanya jika** migrasi baru tidak kompatibel ke belakang. Migrasi CashFlash aditif, jadi biasanya tidak perlu.
4. Jalankan ulang tes dan health check.

Jangan melakukan rollback database tanpa backup terbaru. Perubahan skema bisa menghilangkan kolom/tabel yang dibuat versi baru.

---

## 14. Troubleshooting deployment

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| Halaman putih / 500 | Error PHP, ekstensi kurang, `.env` salah | Cek log server; aktifkan `APP_DEBUG=true` sementara di lokal, bukan produksi. |
| 419 pada semua POST | Cookie session tidak terkirim | Pastikan `APP_URL` benar, HTTPS, dan domain konsisten. |
| `could not find driver` | `pdo_pgsql` tidak aktif | Pasang/aktifkan ekstensi. |
| Koneksi DB ditolak | Kredensial/SSL salah | Cek `DB_*`, `DB_SSLMODE`, CA bundle. |
| Error pooler saat insert | Prepared statement asli di PgBouncer | Pastikan `ATTR_EMULATE_PREPARES => true`, atau pakai endpoint direct. |
| `/mcp` 404 | Rewrite belum aktif | Aktifkan `mod_rewrite`/`AllowOverride`, atau pakai `public/router.php`. Jika `/mcp.php` masih berhasil, masalahnya pasti routing. |
| Connector cloud tidak connect | Server tidak publik, port bukan 443, TLS invalid | Deploy HTTPS publik; cek firewall dan sertifikat. |
| OAuth `redirect_uri` mismatch | Client manual salah callback | Pakai DCR/CIMD atau daftarkan callback persis. |
| Token tiba-tiba invalid | Domain/URL berubah, audience tidak cocok | Samakan `APP_URL`, `MCP_BASE_URL`, `MCP_ISSUER_URL`; autentikasi ulang. |
| Harga/berita kosong | API eksternal down/limit, cache kosong | Cek log, tunggu, cek koneksi keluar, pertimbangkan API key. |
| Email OTP tidak terkirim | SMTP diblokir, App Password salah | Coba port 587, buat App Password baru, cek log. |
| Upload bukti hilang setelah restart | Filesystem PaaS ephemeral | Pasang volume persisten. |
| `bcmath` tidak ada | Konversi ETH/SUI gagal | Aktifkan ekstensi `bcmath`. |
| Dokumentasi bisa diakses publik | `.htaccess` tidak berlaku / Nginx | Pindahkan web root ke `public/` atau tambahkan aturan deny. |

---

## 15. Perintah verifikasi cepat

```bash
# Struktur, route, menu, service, dan lint PHP
php tests/verify_static.php

# Logika MCP tanpa DB/jaringan
php tests/test_mcp.php
# Catatan: tests/test_mcp_quick.php saat ini gagal karena require path salah (lihat AUDIT).

# Aturan MailerService & OTP
php tests/test_reset_flow.php

# Migrasi MCP
php bin/migrate-mcp.php

# Smoke test HTTP (server hidup + token)
MCP_TEST_URL=https://domain-anda.com/mcp \
MCP_TEST_TOKEN=cfl_xxx \
php tests/mcp_smoke.php
```

`verify_static.php` memeriksa autoload seluruh kelas `App\*`, route `market.news` dan token MCP, keberadaan endpoint MCP/OAuth, konfigurasi `mcp.*`, skema tabel MCP, menu `news`, `titles.news`, ekspor `renderNews`, dan lint semua file PHP.

---

## 16. Catatan keamanan operasional

- Jangan menaruh token/API key di dokumentasi, screenshot, tiket, atau chat.
- Batasi akses SSH dan panel hosting; gunakan akun terpisah untuk deployment.
- Aktifkan HTTPS dan HSTS. Jangan mematikan verifikasi TLS untuk "mempercepat" koneksi.
- Review berkala: akun admin, token MCP aktif, connector OAuth, dan log audit.
- Temuan TLS pada `GeminiService` dicatat di [AUDIT.md](AUDIT.md). Perbaikan harus dilakukan di kode dan diuji ulang, bukan dengan mengubah dokumentasi.
- Dokumentasi ini tidak memuat nilai rahasia. Jika menemukan token/password di dokumen lain, anggap sudah bocor dan segera rotasi.

---

Kembali ke [README dokumentasi](README.md) atau lihat [AUDIT.md](AUDIT.md) untuk catatan keamanan.
