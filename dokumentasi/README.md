# Dokumentasi CashFlash

CashFlash adalah aplikasi keuangan pribadi multiuser: mencatat pemasukan/pengeluaran, mengatur anggaran, menabung, mencatat utang-piutang, memantau investasi kripto dan saham Indonesia, membaca berita pasar, serta menyediakan server **MCP** agar aplikasi AI (Claude, ChatGPT, Gemini, Cursor, dan lainnya) dapat membaca dan menulis data keuangan lewat protokol standar.

Dokumentasi ini ditulis untuk dua kelompok pembaca sekaligus:

- **Orang yang paham dasar-dasar pemrograman** tetapi belum mengenal proyek ini. Setiap file penting dijelaskan: letaknya, fungsinya, dan alur kerjanya.
- **Developer/operator** yang perlu merawat, men-deploy, atau menambah fitur tanpa merusak integrasi yang sudah berjalan.

> **Snapshot:** 15 Desember 2026. Semua penjelasan mengacu pada kode di repository ini pada tanggal tersebut. Semua path kode ditulis relatif terhadap **root proyek** (folder yang berisi `app/`, `public/`, `config/`, dan seterusnya).

---

## 1. Mulai dari mana?

| Anda ingin... | Baca |
|---|---|
| Memahami alur aplikasi dari URL sampai database | [01 — Arsitektur & Routing](01-arsitektur-dan-routing.md) |
| Memahami harga saham IDX dan berita Yahoo Finance | [02 — Integrasi Yahoo Finance](02-integrasi-yahoo-finance.md) |
| Memahami harga kripto dan saldo wallet on-chain | [03 — Integrasi CoinGecko](03-integrasi-coingecko.md) |
| Memahami input teks/voice note dengan AI | [04 — Integrasi Gemini](04-integrasi-gemini.md) |
| Memahami email OTP reset password | [05 — Integrasi SMTP](05-integrasi-smtp-email.md) |
| Memahami server MCP, OAuth, token, dan routing-nya | [06 — Cara Kerja MCP](06-mcp-cara-kerja.md) |
| Mencari nama tool, parameter, dan contoh panggilan | [07 — Referensi Tool MCP](07-mcp-referensi-tool.md) |
| Men-deploy, mem-backup, atau merawat server | [08 — Deployment & Operasional](08-deployment-dan-operasional.md) |
| Menghubungkan Claude/ChatGPT/Gemini/Cursor | [Panduan Konektor](panduan-konektor.md) |
| Melihat catatan audit keamanan | [AUDIT.md](AUDIT.md) |

Urutan yang disarankan untuk pemula: **README → 01 → 06 → 07**, lalu dokumen integrasi sesuai kebutuhan.

---

## 2. Ringkasan aplikasi

- **Backend:** PHP 8.2+ native (tanpa Composer, tanpa framework, tanpa Node.js) dengan pola MVC.
- **Database:** PostgreSQL 14+.
- **Frontend:** HTML + CSS + JavaScript vanilla. Dashboard berupa *Single Page Application* (SPA) sederhana berbasis hash (`#dashboard`, `#transactions`, dan seterusnya).
- **Tiga role pengguna:**
  - `user` — pemilik data keuangan; dapat menulis data dan memakai AI.
  - `monitor` — pemantau read-only yang dihubungkan lewat kode undangan; hanya bisa melihat dan melaporkan kejanggalan.
  - `admin` — memverifikasi laporan, menangguhkan akun, dan melihat audit; tidak memiliki akses ke data keuangan pengguna.
- **Autentikasi web:** session PHP + `password_hash()`, CSRF pada semua request non-GET.
- **Autentikasi MCP:** OAuth 2.1 + PKCE atau Personal Access Token (Bearer), bukan cookie.

### Fitur utama

1. **Akun & kas** — rekening bank, kas, e-wallet, saldo tersedia dan saldo terkunci.
2. **Transaksi** — pemasukan, pengeluaran, transfer antar akun, mutasi, ekspor CSV/JSON.
3. **Budgeting** — batas belanja per kategori per bulan, salin anggaran bulan sebelumnya.
4. **Tabungan** — target tabungan dengan dana terkunci per akun.
5. **Utang/piutang** — catatan pihak lawan, sisa nominal, pembayaran yang otomatis membuat transaksi kas.
6. **Investasi kripto** — 20 koin didukung, harga CoinGecko, chart TradingView, perhitungan PnL, impor wallet watch-only.
7. **Investasi saham IDX** — pencatatan lot, harga Yahoo Finance, chart TradingView.
8. **Berita pasar** — agregasi berita Yahoo Finance (RSS + Search API), filter kategori dan portofolio.
9. **Asisten AI Gemini** — teks atau voice note diubah menjadi draft transaksi/akun/anggaran/tabungan/utang/investasi, lalu dikonfirmasi pengguna.
10. **MCP** — 24 tool untuk membaca dan mengubah data keuangan dari aplikasi AI mana pun yang mendukung Model Context Protocol.

---

## 3. Arsitektur sekilas

```text
Browser / klien MCP
        │
        ▼
Web server (Apache/Nginx/PHP built-in)
        │  .htaccess / router.php mengarahkan URL
        ▼
public/*.php  ← "front controller" (pintu masuk tunggal)
        │
        ├── app/bootstrap.php       → config + autoloader + session + DB
        ├── app/bootstrap-mcp.php   → config + autoloader + DB (tanpa session)
        ▼
app/Core/Router.php  → memilih Controller@method berdasarkan action
        ▼
app/Controllers/*    → memvalidasi request, memanggil model/service
        ├── app/Models/*      → query PostgreSQL
        ├── app/Services/*    → Yahoo, CoinGecko, Gemini, SMTP
        └── app/Mcp/*         → JSON-RPC, tool, OAuth, token
        ▼
JSON response  atau  app/Views/*.php (HTML)
```

Detail lengkap ada di [01 — Arsitektur & Routing](01-arsitektur-dan-routing.md).

---

## 4. Struktur folder proyek

```text
cashflash-mcp/
├── .env.example                 # Template variabel environment (tanpa secret)
├── .htaccess                    # Proteksi folder internal untuk shared hosting
├── index.php                    # Redirect ke public/ (shared hosting)
├── dokumentasi/                 # Semua dokumen ini
├── app/
│   ├── bootstrap.php            # Bootstrap web: config, autoload, session, DB
│   ├── bootstrap-mcp.php        # Bootstrap MCP: tanpa session/cookie
│   ├── Core/                    # Infrastruktur: Auth, Database, Request, Response,
│   │                            #   Router, Validation, View, RateLimiter, Helpers
│   ├── Controllers/             # 15 controller + BaseController: Auth, Account, Transaction, Budget,
│   │                            #   Saving, Debt, Investment, News, Ai, App, Page,
│   │                            #   Monitor, Admin, McpToken, OAuth
│   ├── Models/                  # 12 model: query & aturan data keuangan
│   ├── Services/                # 4 integrasi eksternal: Yahoo, CoinGecko, Gemini, SMTP
│   ├── Mcp/                     # Server MCP native (lihat 06)
│   │   ├── JsonRpc.php          # Dispatcher JSON-RPC
│   │   ├── ToolRegistry.php     # Daftar 24 tool + JSON Schema
│   │   ├── Auth/                # TokenGuard, TokenService, OAuthServer
│   │   ├── Http/                # Responder, SessionStore, OAuthResponder, exception
│   │   └── Tools/               # 7 kelas implementasi tool
│   └── Views/                   # auth/index.php, dashboard/app.php, oauth/authorize.php
├── bin/
│   ├── create-admin.php         # Buat admin pertama
│   ├── migrate-mcp.php          # Jalankan semua migrasi SQL secara idempoten
│   ├── mcp-token.php            # CLI buat/list/cabut Personal Access Token
│   ├── mcp-stdio.php            # Adapter stdio untuk klien desktop
│   ├── mcp-http-bridge.php      # stdio → HTTP (PAT)
│   └── mcp-oauth-bridge.php     # stdio → HTTP (OAuth, login lewat browser)
├── config/
│   └── app.php                  # Konfigurasi terpusat seluruh integrasi
├── database/
│   ├── schema.sql               # Skema lengkap untuk instalasi baru
│   └── migrations/              # 001_mcp, 002_integrity, 003_savings_wallet_flow
├── public/                      # Satu-satunya folder yang boleh diakses web
│   ├── .htaccess                # Rewrite MCP/OAuth + header keamanan
│   ├── router.php               # Route untuk PHP built-in server & PaaS
│   ├── index.php                # Halaman login/daftar
│   ├── app.php                  # Shell dashboard SPA
│   ├── api.php                  # Peta action → Controller@method
│   ├── health.php               # Health check
│   ├── mcp.php                  # Endpoint MCP Streamable HTTP
│   ├── mcp-tokens.php           # Halaman kelola PAT
│   ├── oauth/                   # authorize, token, register, revoke, metadata
│   └── assets/                  # CSS, JS, gambar, video login
├── storage/private/
│   ├── cache/crypto/            # Cache harga CoinGecko (60 detik)
│   ├── cache/yahoo/             # Cache harga saham & berita (300 detik)
│   └── evidence/                # Bukti struk laporan (privat)
└── tests/
    ├── verify_static.php        # Cek struktur route/menu/service + lint PHP
    ├── test_mcp.php             # Self-check MCP tanpa DB/jaringan
    ├── test_mcp_quick.php       # Self-check MCP ringkas (belum berfungsi; lihat AUDIT)
    ├── test_reset_flow.php      # Self-check MailerService & aturan OTP
    └── mcp_smoke.php            # Smoke test HTTP ke endpoint MCP
```

---

## 5. Integrasi eksternal

| Layanan | Dipakai untuk | Kode utama | Cache | Dokumen |
|---|---|---|---|---|
| **Yahoo Finance** | Harga saham `.JK` + berita kripto/saham | `app/Services/YahooFinanceService.php` | 300 detik | [02](02-integrasi-yahoo-finance.md) |
| **CoinGecko** | Harga 20 koin (USD & IDR) + dasar nilai wallet | `app/Services/CryptoService.php` | 60 detik | [03](03-integrasi-coingecko.md) |
| **Google Gemini** | Ekstraksi teks/voice menjadi draft keuangan | `app/Services/GeminiService.php` | — | [04](04-integrasi-gemini.md) |
| **SMTP Gmail** | Kirim kode OTP reset password | `app/Services/MailerService.php` | — | [05](05-integrasi-smtp-email.md) |

Semua kunci API dibaca dari `.env` melalui `config/app.php` dan **tidak boleh** ditulis di kode, dokumen, atau repository.

### Ringkasan variabel environment

| Kelompok | Variabel |
|---|---|
| Aplikasi | `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_TIMEZONE`, `SESSION_NAME`, `SESSION_LIFETIME` |
| Database | `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_SSLMODE`, `DB_SSLROOTCERT` (atau `DATABASE_URL`) |
| Gemini | `GEMINI_API_KEY`, `GEMINI_MODEL` |
| CoinGecko | `COINGECKO_API_KEY`, `COINGECKO_BASE_URL` |
| Yahoo | `YAHOO_SAHAM_BASE_URL`, `YAHOO_SEARCH_URL`, `YAHOO_NEWS_RSS_URL`, `YAHOO_SAHAM_CACHE_SECONDS`, `YAHOO_NEWS_CACHE_SECONDS`, `YAHOO_SAHAM_TIMEOUT` |
| Kurs | `USD_IDR_RATE` |
| Upload | `UPLOAD_MAX_BYTES` |
| SMTP | `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM_NAME` |
| MCP | `MCP_ENABLED`, `MCP_BASE_URL`, `MCP_ISSUER_URL`, `MCP_ACCESS_TOKEN_TTL`, `MCP_REFRESH_TOKEN_TTL`, `MCP_DCR_ENABLED`, `MCP_CIMD_ENABLED`, `MCP_PAT_ENABLED`, `MCP_ALLOWED_ORIGINS` |

Contoh lengkap ada di `.env.example`. Jangan pernah meng-commit `.env` asli.

---

## 6. Menjalankan cepat

### Lokal

```bash
cp .env.example .env          # Windows: copy .env.example .env
# isi DB_* dan kunci API di .env

psql -U postgres -d cashflash -f database/schema.sql
php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
php -S 127.0.0.1:8000 -t public public/router.php
```

Buka `http://127.0.0.1:8000`.

### Docker

```bash
docker compose up -d --build
docker compose exec app php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
```

Buka `http://localhost:8000`. Detail deployment, migrasi, Nginx, dan checklist go-live ada di [08 — Deployment & Operasional](08-deployment-dan-operasional.md).

---

## 7. MCP singkat

- **Endpoint remote:** `https://domain-anda.com/mcp` (kanonik; `/mcp.php` tetap berfungsi sebagai alias).
- **Transport:** Streamable HTTP (JSON-RPC 2.0) + adapter stdio untuk klien desktop.
- **Autentikasi:** OAuth 2.1 + PKCE `S256` untuk connector web; Personal Access Token (`Authorization: Bearer cfl_...`) untuk CLI/API.
- **Scope:** `finance:read`, `finance:write`.
- **Tool:** 24, mencakup akun, transaksi, anggaran, tabungan, utang/piutang, investasi, dan ringkasan.
- **Database:** lima tabel `mcp_*` yang dibuat oleh `database/migrations/001_mcp.sql`.

Panduan teknis: [06 — Cara Kerja MCP](06-mcp-cara-kerja.md). Referensi tool: [07 — Referensi Tool MCP](07-mcp-referensi-tool.md). Cara menghubungkan aplikasi: [panduan-konektor.md](panduan-konektor.md).

---

## 8. Glosarium

| Istilah | Arti sederhana |
|---|---|
| **MVC** | Pola memisahkan data (Model), tampilan (View), dan pengatur request (Controller). |
| **Front controller** | Satu file PHP yang menjadi pintu masuk semua request, lalu meneruskannya ke kode yang tepat. |
| **Route / action** | Nama perintah yang dikirim klien, misalnya `transactions.create`, yang dipetakan ke `TransactionController::create`. |
| **Service** | Kelas yang menangani hal khusus di luar database, misalnya memanggil API Yahoo atau mengirim email. |
| **Cache** | Salinan data sementara agar tidak memanggil API eksternal terlalu sering. |
| **Token** | String rahasia pengganti password untuk aplikasi/klien. |
| **PAT** | *Personal Access Token* — token yang dibuat pengguna untuk satu klien tertentu. |
| **OAuth** | Standar agar aplikasi lain mendapat izin terbatas tanpa mengetahui password pengguna. |
| **PKCE** | Pengaman tambahan pada OAuth untuk aplikasi publik; CashFlash mewajibkan metode `S256`. |
| **Scope** | Batas izin token, misalnya hanya boleh membaca (`finance:read`). |
| **JSON-RPC** | Format pesan `{jsonrpc, id, method, params}` untuk memanggil fungsi lewat jaringan. |
| **Streamable HTTP** | Transport MCP lewat HTTP POST; satu URL untuk banyak pesan. |
| **stdio** | Transport MCP lewat input/output proses, dipakai klien desktop. |
| **MCP** | *Model Context Protocol* — protokol standar agar aplikasi AI bisa memakai tool eksternal. |
| **PnL** | *Profit and Loss* — selisih nilai pasar dibanding modal. |
| **Watch-only wallet** | Wallet yang hanya alamat publiknya disimpan; private key tidak pernah diminta. |

---

## 9. Catatan keamanan dan batasan

- Dokumen ini **tidak memuat token, password, API key, atau email pribadi**. Jika menemukan nilai seperti itu di dokumen lain, anggap sudah bocor dan segera rotasi.
- Folder `dokumentasi/` diblokir dari akses web lewat `.htaccess` root. Dokumentasi tetap dapat dibaca dari file lokal atau GitHub.
- `GeminiService` saat ini mematikan verifikasi sertifikat TLS pada request keluar (`CURLOPT_SSL_VERIFYPEER => false`). Ini dicatat sebagai temuan di [AUDIT.md](AUDIT.md) dan sebaiknya diperbaiki di kode, bukan di dokumentasi.
- Yahoo Finance bukan API resmi berbayar. Perubahan kebijakan/rate limit di sisi Yahoo dapat membuat harga atau berita kosong sementara; aplikasi memakai cache dan data lama sebagai fallback.
- CoinGecko public API memiliki batas pemakaian. Untuk produksi ramai, gunakan API key/demo key dan pantau cache.
- Fitur AI mengirim teks/audio ke Google Gemini. Jangan memasukkan data yang tidak boleh diproses pihak ketiga.
- Aplikasi tidak menyimpan private key, seed phrase, atau kredensial wallet. Wallet hanya bersifat *watch-only*.

---

## 10. Status dokumentasi

| Dokumen | Status | Terakhir disesuaikan dengan kode |
|---|---|---|
| `README.md` | Baru | 15 Des 2026 |
| `01-arsitektur-dan-routing.md` | Baru | 15 Des 2026 |
| `02-integrasi-yahoo-finance.md` | Baru | 15 Des 2026 |
| `03-integrasi-coingecko.md` | Baru | 15 Des 2026 |
| `04-integrasi-gemini.md` | Baru | 15 Des 2026 |
| `05-integrasi-smtp-email.md` | Baru | 15 Des 2026 |
| `06-mcp-cara-kerja.md` | Baru | 15 Des 2026 |
| `07-mcp-referensi-tool.md` | Baru | 15 Des 2026 |
| `08-deployment-dan-operasional.md` | Diperbarui dari README lama | 15 Des 2026 |
| `AUDIT.md` | Diperbarui | 15 Des 2026 |
| `panduan-konektor.md` | Disinkronkan | 15 Des 2026 |

Dokumen ini menjelaskan kode apa adanya. Jika kode berubah, perbarui dokumen pada bagian yang terdampak dan catat tanggalnya.
