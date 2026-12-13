# CashFlash by team three — Multiuser Finance & Crypto Workspace

Aplikasi manajemen keuangan pribadi, pemantauan kolaboratif, dan portofolio investasi dengan backend **PHP Native MVC** & **PostgreSQL**. Arsitektur: `Model` (data/DB), `View` (template PHP + modul view SPA), `Controller` (orkestrasi request), `Service` (integrasi eksternal), dan `Core` (infrastruktur). Tampilan bertema keuangan: navy premium, koin emas, kartu debit perbankan, dan background finansial modern.

## Status Sistem

- Autentikasi email/password berbasis PHP Session aman dan `password_hash()`; CSRF pada semua request non-GET.
- Tiga role terpisah: `user` (pengelola keuangan), `monitor` (pemantau read-only), `admin` (audit & verifikasi).
- Visual kartu rekening & kas bergaya kartu ATM perbankan (chip debit, nomor kartu tersamar, saldo tersedia/terkunci).
- Modul transaksi, mutasi, budgeting per bulan, tabungan terkunci, hutang/piutang, dan ekspor CSV/JSON.
- Relasi aman pemilik–pemantau menggunakan kode unik 10-karakter sekali pakai dari ID Card Pemantau.
- Pelaporan kejanggalan oleh pemantau, upload bukti struk oleh pemilik, dan verifikasi netral oleh admin.
- Opsi penangguhan akun 1 hari oleh admin jika pemilik mengabaikan permintaan bukti pada laporan aktif.
- AI Gemini multimodal (teks dan voice note rekaman suara) untuk pembuatan draft transaksi otomatis.
- **MCP (Model Context Protocol)** — ChatGPT, Claude, Claude Code, Cursor, dan klien MCP lain dapat melihat, mencatat, dan mengubah transaksi, akun, anggaran, tabungan, hutang/piutang, serta investasi lewat protokol standar. Autentikasi OAuth 2.1 + PKCE untuk connector web dan Personal Access Token untuk klien API/CLI.
- Portofolio kripto BTC, ETH, SOL, BNB dengan integrasi harga CoinGecko, TradingView Real-Time Chart, kalkulasi Unrealized PnL, analisis perbandingan modal vs nilai pasar, serta histori harga entry dan transaksi tanpa refresh halaman.
- Portofolio saham BEI/IDX dengan harga real-time Yahoo Finance, chart TradingView, dan pencatatan transaksi lot.
- **Berita Pasar (News)** di menu `Tools` khusus role `user`: agregasi berita Yahoo Finance (RSS + Search API) untuk kripto & saham Indonesia, filter kategori, filter "hanya aset saya", cache 5 menit, serta penanda berita yang terkait portofolio — sebagai bahan analisis & literasi investasi.

## Persyaratan Server

- PHP 8.2+ (direkomendasikan PHP 8.3+).
- Ekstensi PHP: `pdo`, `pdo_pgsql`, `fileinfo`, `openssl`, `json`, `session`, `simplexml`/`libxml` (untuk RSS berita Yahoo Finance), `curl` (opsional; ada fallback `allow_url_fopen`).
- `allow_url_fopen=On` untuk koneksi API eksternal (Gemini, CoinGecko, Yahoo Finance) bila cURL tidak tersedia.
- PostgreSQL 14+.
- Apache: aktifkan `mod_rewrite`, `mod_headers`, `mod_authz_core`, dan izinkan `AllowOverride All` agar `.htaccess` berfungsi. Nginx: terjemahkan aturan `.htaccess` di bawah (lihat bagian VPS).
- Folder `storage/private/evidence/`, `storage/private/cache/crypto/`, dan `storage/private/cache/yahoo/` harus dapat ditulis oleh pengguna web server (`www-data`/`apache`). Aplikasi membuat folder otomatis bila belum ada, tetapi izin tulis tetap wajib.
- Letakkan file `.env` di luar jangkauan web. `.htaccess` root sudah memblokir akses langsung ke `.env`, `app/`, `config/`, `database/`, `bin/`, `storage/`, dan `tests/`; bila DocumentRoot diarahkan ke `public/`, semua folder itu otomatis tidak bisa diakses.

## Menjalankan di Lokal (Pengembangan)

1. Salin `.env.example` menjadi `.env`, sesuaikan kredensial PostgreSQL dan kunci API.
2. Buat database PostgreSQL bernama `cashflash`.
   Bila Anda sudah punya database lokal dari versi lama (mis. `KasFlow-MCP`), tidak perlu rename: cukup biarkan `DB_NAME` di `.env` menunjuk ke nama database lama tersebut.
3. Impor skema tabel:

   ```bash
   psql -U postgres -d cashflash -f database/schema.sql
   ```

4. Buat akun Administrator pertama melalui CLI terminal:

   ```bash
   php bin/create-admin.php "Administrator" admin@example.com "password-kuat"
   ```

5. Jalankan server lokal PHP:

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

6. Buka `http://127.0.0.1:8000` di peramban.

## Menjalankan dengan Docker

Docker Compose menyediakan Apache + PHP 8.3 dan PostgreSQL 16 dalam satu perintah.

1. (Opsional) Salin `.env.example` menjadi `.env` untuk mengisi kunci API (Gemini, CoinGecko, SMTP).
   Variabel `DB_*` di `.env` **diabaikan** di dalam container karena Compose memakai service `db`.
2. Bangun dan jalankan:

   ```bash
   docker compose up -d --build
   ```

3. Buka `http://localhost:8000`. Ubah port host lewat `APP_PORT` (mis. `APP_PORT=9000 docker compose up -d`). Port di dalam container selalu `3000` (Apache sesuai Dockerfile); bila mengubah `APP_PORT`, set juga `APP_URL` agar alamat aplikasi dan cookie konsisten.
4. Buat admin pertama:

   ```bash
   docker compose exec app php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
   ```

Catatan:

- Skema `database/schema.sql` diimpor otomatis **hanya saat volume database pertama kali dibuat**.
  Untuk mengimpor ulang pada volume yang sudah ada:
  `docker compose exec -T db psql -U cashflash -d cashflash -f /docker-entrypoint-initdb.d/01-schema.sql`
- Kode sumber di-bind mount ke container, jadi edit file langsung terlihat tanpa rebuild. Folder `storage/private` memakai named volume tersendiri agar izin tulis `www-data` dari image tetap berlaku.
- `APP_DEBUG` default `false` di Compose. Untuk development, set `APP_DEBUG=true` di `.env` sebelum `docker compose up`.
- Data PostgreSQL tersimpan di named volume `pgdata`; `docker compose down` tidak menghapusnya
  (tambahkan `-v` hanya jika ingin mengosongkan database).
- Kredensial database lokal dapat diubah lewat `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD`
  di file `.env` (dibaca Compose) sebelum `docker compose up -d`.
- Log aplikasi: `docker compose logs -f app`; masuk container: `docker compose exec app bash`.

### Migrasi volume lama `kasflow` → `cashflash`

Bila `pgdata` sudah terisi dari versi sebelum rebranding, database/role di dalamnya masih bernama `kasflow`.
Jalankan sekali sebelum menyalakan ulang Compose (container DB harus hidup):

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

Volume baru tidak perlu langkah ini — Compose langsung membuat database `cashflash` dari `database/schema.sql`.

> **Catatan nama volume:** Compose memakai nama folder proyek sebagai prefix volume (`<folder>_pgdata`). Bila folder proyek sudah di-rename dari `kasflow-dev-mcp`, Compose akan membuat volume baru yang kosong. Pilih salah satu:
> - jalankan dengan nama proyek lama: `docker compose -p kasflow-dev-mcp up -d`, atau
> - set `COMPOSE_PROJECT_NAME=kasflow-dev-mcp` di `.env`, atau
> - pindahkan data lama secara sadar: `docker run --rm -v kasflow-dev-mcp_pgdata:/from -v cashflash-mcp_pgdata:/to alpine sh -c "cp -a /from/. /to/"` (sesuaikan nama volume dengan hasil `docker volume ls`).
> Container lama (`kasflow-app`, `kasflow-db`) juga bisa dihapus sekali dengan `docker rm -f kasflow-app kasflow-db`.

## Panduan Deployment (Mudah & Fleksibel)

Aplikasi ringan tanpa `composer`, `node_modules`, atau build tools. Dockerfile di repo siap dipakai untuk produksi; `docker-compose.yml` ditujukan untuk pengembangan lokal.

### 1. Shared Hosting / cPanel
- Unggah seluruh folder proyek ke `public_html` atau subfolder domain.
- File `index.php` di root proyek mengalihkan pengunjung ke folder `public/` memakai URL absolut, sehingga tetap benar di domain utama maupun subfolder.
- `.htaccess` root memblokir akses web langsung ke `.env`, `app/`, `config/`, `database/`, `bin/`, `storage/`, dan `tests/`. Pastikan `AllowOverride All` aktif; bila tidak, arahkan DocumentRoot ke `public/` lewat cPanel.
- Buat database PostgreSQL via cPanel, impor `database/schema.sql`.
- Salin `.env.example` jadi `.env` dan isi kredensial DB, `APP_URL=https://domain-anda.com`, `APP_ENV=production`, `APP_DEBUG=false`.
- Beri izin tulis pada `storage/private/` (via File Manager cPanel: chmod 770/775).

### 2. VPS (Ubuntu / Debian dengan Nginx atau Apache)
- Arahkan `DocumentRoot` (Apache) atau `root` (Nginx) langsung ke folder `public/` — ini pilihan paling aman karena kode & data privat berada di luar web root.
- **Apache**:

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

- **Nginx**:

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

- Izin tulis: `chown -R www-data:www-data /var/www/cashflash/storage && chmod -R 770 /var/www/cashflash/storage`.
- Untuk HTTPS, pasang sertifikat lalu set `APP_URL=https://domain-anda.com`. Cookie session otomatis memakai flag `Secure` (termasuk di balik reverse proxy).

### 3. Cloud PaaS (Railway / Render / Heroku / Fly.io)
- Tambahkan plugin PostgreSQL dan impor `database/schema.sql`.
- Isi variabel environment di dashboard sesuai `.env.example`. Wajib: `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, dan `DB_*`. Untuk DB cloud, gunakan `DB_SSLMODE=verify-full` serta `DB_SSLROOTCERT=system` bila runtime memakai libpq 17+; bila tidak, isi `DB_SSLROOTCERT` dengan CA bundle dari provider. Jangan mematikan verifikasi sertifikat.
- Start command: `php -S 0.0.0.0:$PORT -t public` (gunakan `$PORT` persis seperti yang diberikan platform). Built-in server PHP hanya single-threaded — memadai untuk traffic ringan; untuk produksi dengan traffic tinggi gunakan PHP-FPM + Nginx (atau Dockerfile yang tersedia).
- Health check path: `/health.php` (selalu mengembalikan `200` JSON tanpa bergantung pada DB).
- **Penting**: filesystem PaaS umumnya ephemeral. Bukti struk dan cache di `storage/private/` akan hilang saat container restart — pasang volume persisten bila fitur upload bukti dipakai.

### Checklist sebelum go-live

1. `php tests/verify_static.php` lolos di lingkungan produksi.
2. `.env` berisi `APP_NAME=CashFlash`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` dengan domain & skema yang benar, dan TLS DB dengan verifikasi sertifikat (`DB_SSLMODE=verify-full` + CA sistem atau CA bundle provider).
3. `.env` tidak ikut ter-unggah/ter-commit (hanya `.env.example` di repository).
4. Endpoint `https://domain-anda.com/health.php` mengembalikan `{"ok":true,...}`.
5. `/api.php?action=auth.csrf` merespons JSON; `/app.php` mengalihkan ke `/index.php` saat belum login.
6. Coba `https://domain-anda.com/.env` dan `/app/bootstrap.php` → harus `403 Forbidden`.
7. Folder `storage/private/` dapat ditulis web server; upload bukti berhasil.
8. Buat admin pertama: `php bin/create-admin.php "Administrator" admin@domain.com "PasswordMinimal12"`.
9. Rotasi semua kunci/API yang pernah tersimpan di `.env` sebelum repository dipublikasikan.
10. `php bin/migrate-mcp.php` berhasil dan `MCP_BASE_URL`/`MCP_ISSUER_URL` memakai HTTPS yang sama dengan URL klien.
11. `GET https://domain-anda.com/.well-known/oauth-authorization-server` dan `/.well-known/oauth-protected-resource` mengembalikan JSON.
12. `POST /mcp.php` tanpa Bearer mengembalikan `401` dengan `WWW-Authenticate: Bearer resource_metadata="..."`.
13. Uji alur OAuth dari connector ChatGPT/Claude.ai, atau smoke test dengan PAT (lihat atas).

### Troubleshooting

- **Data INSERT/UPDATE tidak tersimpan, log berisi `Foreign key violation ... id_pelaku`:** penyebabnya adalah koneksi ke endpoint *pooler* (mis. Neon `-pooler`, Supabase, PgBouncer) dengan prepared statement asli. `app/Core/Database.php` sudah memakai `ATTR_EMULATE_PREPARES => true` agar `BEGIN`/`COMMIT` tetap atomik di pooler. Pastikan file `Database.php` di server sudah berisi pengaturan tersebut, lalu restart PHP/container. Alternatif: pakai endpoint *direct* Neon (tanpa `-pooler`) pada `DB_HOST`.
- **`Audit log failure: ... id_pelaku ... not present in table pengguna`:** audit log kini otomatis menyimpan log tanpa `id_pelaku` bila akun pelaku sudah dihapus. Error ini tidak menggagalkan transaksi utama, tetapi tetap sebaiknya dicek apakah akun yang bersangkutan sengaja dihapus.
- **Semua request non-GET mendapat `419`:** cookie session tidak terkirim. Pastikan `APP_URL` memakai skema `https://` dan domain yang sama dengan alamat yang dibuka, serta `secure` cookie terdeteksi (Reverse proxy sudah didukung lewat `X-Forwarded-Proto`).

## Struktur Proyek

```text
cashflash/
├── .env.example               # Template variabel environment (tanpa secret)
├── .gitignore                 # Abaikan .env, log, & data runtime
├── .htaccess                  # Proteksi folder internal (shared hosting)
├── README.md                  # Dokumentasi proyek & deployment
├── index.php                  # Redirect absolut ke public/ (shared hosting)
├── app/
│   ├── bootstrap.php          # Config + autoloader PSR-4 App\* + session + DB
│   ├── Core/                  # Auth, Database, Request, Response, Router, Validation, View, Helpers
│   ├── Controllers/           # Account, Admin, Ai, App, Auth, Budget, Debt, Investment,
│   │                          #   McpToken, OAuth, Monitor, News, Page, Saving, Transaction
│   ├── Mcp/                   # JsonRpc, ToolRegistry, Auth/, Http/, Tools/ (server MCP native)
│   ├── Models/                # Account, Admin, AiDraft, Base, Budget, Dashboard, Debt,
│   │                          #   Investment, Monitor, Saving, Transaction, User
│   ├── Services/              # CryptoService, GeminiService, MailerService, YahooFinanceService
│   └── Views/
│       ├── auth/index.php     # Halaman masuk & daftar
│       ├── dashboard/app.php  # Shell SPA dashboard (sidebar + area konten)
│       └── oauth/authorize.php# Login + consent OAuth 2.1 untuk connector MCP
├── bin/
│   ├── create-admin.php       # Script CLI pembuatan akun admin pertama
│   ├── migrate-mcp.php        # Migrasi idempoten tabel MCP untuk DB existing
│   ├── mcp-token.php          # CLI buat/list/cabut Personal Access Token
│   ├── mcp-stdio.php          # Adapter stdio MCP untuk Claude Desktop / Cursor
│   ├── mcp-http-bridge.php    # Jembatan stdio → http://127.0.0.1:8000/mcp.php
│   └── mcp-oauth-bridge.php   # Jembatan stdio + OAuth (akun terakhir login)
├── config/
│   └── app.php                # Konfigurasi terpusat (DB, Gemini, CoinGecko, Yahoo, SMTP, MCP)
├── database/
│   ├── schema.sql             # Skema tabel PostgreSQL (termasuk tabel mcp_*)
│   └── migrations/
│       └── 001_mcp.sql        # Migrasi MCP untuk instalasi existing
├── public/                    # Web root publik
│   ├── .htaccess              # Rewrite MCP/OAuth, DirectoryIndex & header keamanan (Apache)
│   ├── index.php              # Front controller halaman auth (PageController::authPage)
│   ├── app.php                # Front controller shell dashboard (PageController::dashboardPage)
│   ├── api.php                # Front controller API: peta action → Controller@method
│   ├── health.php             # Endpoint health check untuk PaaS/load balancer
│   ├── mcp.php                # Endpoint MCP Streamable HTTP (Bearer token)
│   ├── mcp-tokens.php         # Halaman kelola Personal Access Token
│   ├── oauth/                 # authorize, token, register, revoke, metadata (discovery)
│   └── assets/
│       ├── css/               # app.css, finance-theme.css, cashflash-theme.css, layout.css, news.css
│       ├── img/               # Logo, favicon, pattern, ikon koin
│       ├── js/                # inti.js, user.js, news.js, pemantau.js, admin.js, app-asisten.js, app.js, auth.js
│       └── vid/auth-bg.mp4    # Video background halaman login
├── storage/private/
│   ├── cache/crypto/          # Cache harga CoinGecko
│   ├── cache/yahoo/           # Cache harga saham & berita Yahoo Finance
│   └── evidence/              # Simpanan privat bukti struk laporan
└── tests/
    ├── test_reset_flow.php    # Self-check MailerService, OTP, session expiration
    ├── test_mcp.php            # Self-check PKCE, token, tool registry & dispatcher
    ├── mcp_smoke.php          # Smoke test HTTP end-to-end ke endpoint MCP
    └── verify_static.php      # Self-check struktur route/menu/service & lint PHP
```

## Endpoint API

Semua endpoint dipanggil lewat `api.php?action=<nama>`. **Semua** request non-GET (termasuk `auth.login` dan `auth.register`) wajib menyertakan header `X-CSRF-Token`; token dapat diambil dari `<meta name="csrf-token">` atau endpoint `auth.csrf`.

| Grup | Action utama |
|---|---|
| Autentikasi | `auth.csrf`, `auth.me`, `auth.register`, `auth.login`, `auth.logout`, `profile.update`, `auth.forgot_password`, `auth.reset_password` |
| Bootstrap | `app.bootstrap` |
| Keuangan | `accounts.save`, `accounts.archive`, `transactions.create/update/delete`, `budgets.save`, `budgets.copy_previous`, `savings.*`, `debts.*` |
| AI | `ai.parse`, `ai.confirm`, `ai.cancel` |
| Investasi | `crypto.prices`, `crypto.wallet.save`, `crypto.holding.save`, `crypto.trade`, `investments.trade`, `market.stocks`, `market.stock.quotes`, `market.stock.quote` |
| **Berita** | `market.news` — parameter: `category=all|crypto|stock`, `limit=4..30`, `portfolio=1`, `force=1` |
| Pemantau & Admin | `monitor.*`, `reports.*`, `admin.*` |

Contoh respons `market.news`:

```json
{
  "ok": true,
  "news": [{ "id": "...", "title": "...", "summary": "...", "url": "...",
             "publisher": "...", "published_at": "...", "thumbnail": null,
             "category": "crypto", "matched_assets": ["BTC"], "in_portfolio": true }],
  "owned_crypto": ["BTC"], "owned_stocks": ["BBRI"],
  "source": "Yahoo Finance", "fetched_at": "...", "cached": false, "stale": false
}
```

## MCP — Menghubungkan AI ke CashFlash

CashFlash menyediakan MCP melalui **Streamable HTTP** (`/mcp.php`, atau `/mcp` bila rewrite aktif) dan **stdio** untuk klien desktop. Endpoint HTTP mendukung siklus handshake MCP `2025-03-26`, `2025-06-18`, `2025-11-25` serta siklus stateless `2026-07-28`; klien desktop stdio menggunakan dispatcher tool yang sama. Transport HTTP lama berbasis SSE satu endpoint tidak disediakan. Karena tiap host dapat membatasi transport dan metode autentikasi, kecocokan tetap bergantung pada fitur yang didukung klien tersebut.

Jika klien mengakses endpoint langsung dari browser, masukkan origin halaman host itu ke `MCP_ALLOWED_ORIGINS` (pisahkan beberapa origin dengan koma). Klien server-side dan stdio tidak memerlukan pengaturan CORS.

Panduan koneksi lintas platform (ChatGPT, Claude, Gemini, Cursor, dll., termasuk template prompt agar agent yang mengkoneksikan sendiri) ada di [`panduan-konektor.md`](panduan-konektor.md).

### 1. Aktivasi & migrasi

```bash
# Database yang sudah berjalan (Docker hanya mengimpor schema saat volume pertama):
php bin/migrate-mcp.php

# Salin .env.example → .env lalu set (WAJIB HTTPS untuk ChatGPT/Claude.ai):
#   MCP_ENABLED=true
#   MCP_BASE_URL=https://domain-anda.com/mcp.php
#   MCP_ISSUER_URL=https://domain-anda.com
#   APP_URL=https://domain-anda.com
```

Pastikan `MCP_BASE_URL` persis sama dengan URL yang didaftarkan di klien — token OAuth diikat pada URL ini (audience binding).

### 2. Autentikasi

| Klien | Metode |
|---|---|
| ChatGPT Custom Connectors, Claude.ai Connectors | OAuth 2.1 + PKCE (`S256`) — klik Connect, login CashFlash, setujui scope |
| Claude Code, Cursor, Claude Desktop | Personal Access Token lewat `Authorization: Bearer ...` atau adapter stdio |
| OpenAI Responses API / klien API lain | `tools: [{type:"mcp", server_url:"...", headers:{Authorization:"Bearer ..."}}]` |

Endpoint discovery yang disediakan:

| Path | Isi |
|---|---|
| `/.well-known/oauth-protected-resource` | RFC 9728 — resource & issuer |
| `/.well-known/oauth-authorization-server` | RFC 8414 — endpoint OAuth, PKCE, scope |
| `/oauth/authorize.php` | Login + halaman persetujuan |
| `/oauth/token.php` | `authorization_code` & `refresh_token` (rotasi) |
| `/oauth/register.php` | Dynamic Client Registration (RFC 7591) |
| `/oauth/revoke.php` | Pencabutan token (RFC 7009) |
| `/mcp.php` | JSON-RPC: `initialize`, `notifications/initialized`, `ping`, `tools/list`, `tools/call`, `server/discover` |

Response `401` menyertakan header `WWW-Authenticate: Bearer resource_metadata="..."`, sehingga klien MCP otomatis memulai alur OAuth.

### 3. Personal Access Token

```bash
# Buat (token mentah hanya ditampilkan sekali)
php bin/mcp-token.php create admin@domain.com "ChatGPT Desktop" "finance:read finance:write" 30

# Lihat / cabut
php bin/mcp-token.php list admin@domain.com
php bin/mcp-token.php revoke cfl_xxxxxxxxxxxx   # 12 karakter pertama, termasuk cfl_
```

Juga tersedia di dashboard: `public/mcp-tokens.php`, atau lewat API `mcp.tokens.list`, `mcp.tokens.create`, `mcp.tokens.revoke` (memakai session + CSRF aplikasi).

Contoh konfigurasi `claude_desktop_config.json` / `.mcp.json` (langsung menjalankan tool lewat stdio):

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash/bin/mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_...." }
    }
  }
}
```

Bila server dijalankan dengan `php -S 127.0.0.1:8000 -t public`, pakai jembatan HTTP agar Claude Desktop tetap mendaftarkannya sebagai local MCP server:

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash/bin/mcp-http-bridge.php"],
      "env": {
        "MCP_URL": "http://127.0.0.1:8000/mcp.php",
        "MCP_TOKEN": "cfl_...."
      }
    }
  }
}
```

Agar Claude selalu memakai **akun yang terakhir kali login** (cocok sebelum deploy: tidak ada token statis di config), gunakan `bin/mcp-oauth-bridge.php`:

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash/bin/mcp-oauth-bridge.php"],
      "env": {
        "MCP_URL": "http://127.0.0.1:8000/mcp.php",
        "MCP_ISSUER": "http://127.0.0.1:8000",
        "MCP_TOKEN_FILE": "C:/path/ke/cashflash/storage/private/mcp/claude-desktop-oauth.json"
      }
    }
  }
}
```

Saat pertama kali Claude Desktop membuka server ini, browser akan menampilkan halaman login CashFlash + consent. Token access/refresh disimpan di `MCP_TOKEN_FILE` dan di-refresh otomatis. Untuk berpindah akun, hapus file itu lalu restart Claude Desktop dan login dengan akun lain.

Lokasi config Claude Desktop bisa berbeda pada instalasi portabel/kustom, misalnya `%LOCALAPPDATA%\Claude-Data\<id>\claude_desktop_config.json` — edit file yang benar-benar dipakai aplikasi, lalu quit total & restart Claude Desktop.

### 4. Tool yang tersedia

| Grup | Tool | Scope |
|---|---|---|
| Akun | `list_accounts`, `create_account`, `update_account`, `archive_account` | read / write |
| Transaksi | `list_transactions`, `get_transaction`, `create_transaction`, `update_transaction`, `delete_transaction` | read / write |
| Anggaran | `list_budgets`, `set_budget`, `copy_budget_previous_month` | read / write |
| Tabungan | `list_savings`, `create_saving`, `contribute_saving`, `withdraw_saving` | read / write |
| Hutang/piutang | `list_debts`, `create_debt`, `record_debt_payment` | read / write |
| Investasi | `list_investments`, `record_investment_trade` | read / write |
| Ringkasan | `get_financial_summary`, `list_categories` | read |

Semua nominal dalam **IDR**. Tool tulis langsung disimpan dan dicatat di `log_aktivitas` sebagai `mcp.tool_call` (token mentah tidak pernah dicatat). Tambahkan `"dry_run": true` pada argumen untuk melihat validasi tanpa menyimpan. Kategori dinormalisasi oleh aplikasi; panggil `list_categories` dan `list_accounts` sebelum menulis.

### 5. Keamanan

- Endpoint `/mcp.php` **hanya** menerima Bearer token; cookie session diabaikan (tidak ada CSRF pada protokol).
- Role `monitor` hanya mendapat `finance:read`; `admin` tidak mendapat scope keuangan.
- Token disimpan sebagai SHA-256, access token 1 jam, refresh token 30 hari dengan rotasi.
- PKCE `S256` wajib; `redirect_uri` dicocokkan persis; cookie `Secure` mengikuti `X-Forwarded-Proto`.
- Header `Origin` divalidasi (`MCP_ALLOWED_ORIGINS`) untuk mencegah DNS rebinding.

Rewrite Nginx bila DocumentRoot = `public/`:

```nginx
location = /mcp { rewrite ^ /mcp.php last; }
location = /.well-known/oauth-authorization-server { rewrite ^ /oauth/metadata.php last; }
location ~ ^/\.well-known/oauth-protected-resource { rewrite ^ /oauth/metadata.php last; }
location ~ ^/oauth/(authorize|token|register|revoke|metadata)$ { rewrite ^ /oauth/$1.php last; }
```

## Pemeriksaan & Pengujian

```bash
# Lint seluruh file PHP
php -l app/bootstrap.php   # ulangi untuk file lain, atau gunakan verify_static.php

# Self-check struktural + lint otomatis
php tests/verify_static.php

# Self-check alur reset kata sandi
php tests/test_reset_flow.php

# Self-check logika MCP (PKCE, token, tool registry, dispatcher; tanpa DB)
php tests/test_mcp.php

# Migrasi tabel MCP pada database existing
php bin/migrate-mcp.php

# Smoke test endpoint (server harus berjalan & token tersedia)
MCP_TEST_URL=https://domain-anda.com/mcp.php MCP_TEST_TOKEN=cfl_xxx php tests/mcp_smoke.php
```

`verify_static.php` memeriksa: autoload seluruh kelas `App\*` (termasuk `App\Mcp\*`), terdaftarnya `market.news` dan route token MCP, keberadaan berkas endpoint MCP/OAuth, konfigurasi `mcp.*`, skema tabel MCP, menu `news` di `Tools`, `titles.news`, ekspor `renderNews`, dan hasil lint semua file PHP.
