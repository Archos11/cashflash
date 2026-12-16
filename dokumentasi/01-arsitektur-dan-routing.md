# 01 — Arsitektur & Routing

Dokumen ini menjelaskan **bagaimana sebuah klik atau request berjalan di CashFlash**, dari URL sampai database dan kembali lagi. Setelah membaca ini, Anda seharusnya bisa menjawab: "File mana yang harus saya buka kalau tombol X tidak bekerja?"

Semua path ditulis relatif terhadap root proyek.

---

## 1. Analogi singkat

Bayangkan aplikasi seperti sebuah kantor layanan:

1. **Web server** adalah satpam di pintu depan. Ia hanya mengizinkan pengunjung masuk ke area publik (`public/`).
2. **Front controller** (`public/api.php`, `public/app.php`) adalah resepsionis. Semua orang masuk lewat satu pintu yang sama.
3. **Router** adalah papan petunjuk. Ia melihat "action" yang diminta, lalu mengarahkan ke meja yang tepat.
4. **Controller** adalah petugas meja. Ia memeriksa formulir (validasi), memanggil bagian lain, lalu memberi jawaban.
5. **Model** adalah arsip database. Hanya model yang berbicara langsung dengan PostgreSQL.
6. **Service** adalah mitra eksternal: Yahoo Finance, CoinGecko, Google Gemini, dan server SMTP.
7. **View** adalah tampilan HTML yang dilihat pengguna.

---

## 2. Peta entry point (pintu masuk)

| URL / file | File PHP | Fungsi |
|---|---|---|
| `/` (shared hosting) | `index.php` | Mengalihkan pengunjung ke `public/` memakai URL absolut. |
| `/index.php` (web root = `public/`) | `public/index.php` | Menampilkan halaman login/daftar lewat `PageController::authPage()`. |
| `/app.php` | `public/app.php` | Menampilkan shell dashboard SPA lewat `PageController::dashboardPage()`. |
| `/api.php?action=...` | `public/api.php` | API pusat: memetakan action ke controller. |
| `/mcp` (kanonik) atau `/mcp.php` (alias) | `public/mcp.php` | Endpoint MCP Streamable HTTP (Bearer token). |
| `/mcp-tokens.php` | `public/mcp-tokens.php` | Halaman web kelola Personal Access Token (session + CSRF). |
| `/oauth/authorize.php` | `public/oauth/authorize.php` | Halaman login + persetujuan OAuth. |
| `/oauth/token.php` | `public/oauth/token.php` | Tukar authorization code / refresh token. |
| `/oauth/register.php` | `public/oauth/register.php` | Dynamic Client Registration (DCR). |
| `/oauth/revoke.php` | `public/oauth/revoke.php` | Pencabutan token. |
| `/oauth/metadata.php` | `public/oauth/metadata.php` | Metadata discovery OAuth. |
| `/health.php` | `public/health.php` | Health check untuk load balancer/PaaS. |
| `/.well-known/oauth-authorization-server` | rewrite ke `public/oauth/metadata.php` | Discovery OAuth (RFC 8414). |
| `/.well-known/oauth-protected-resource` | rewrite ke `public/oauth/metadata.php` | Protected Resource Metadata (RFC 9728). |

### Mengapa ada dua `index.php`?

- `index.php` di **root** hanya untuk shared hosting yang document root-nya adalah folder proyek. Ia tidak menjalankan aplikasi; ia hanya mengarahkan ke `public/`.
- `public/index.php` adalah halaman aplikasi sebenarnya.
- Jika hosting Anda sudah mengarahkan DocumentRoot ke `public/` (pilihan paling aman), file `index.php` root tidak pernah dipakai.

---

## 3. Bootstrap: menyiapkan aplikasi

### `app/bootstrap.php` — untuk halaman web dan API

Urutan kerjanya:

1. Memuat `config/app.php` menjadi variabel `$config`.
2. Mematikan `display_errors` bila `APP_DEBUG` tidak aktif atau `APP_ENV=production`.
3. Mendaftarkan **autoloader PSR-4**: kelas `App\Foo\Bar` otomatis dicari di `app/Foo/Bar.php`. Tidak perlu `require` manual.
4. `Database::configure($config)` menyiapkan koneksi PDO.
5. `Auth::startSession($config)` memulai session dengan cookie `HttpOnly`, `SameSite=Lax`, dan `Secure` bila HTTPS terdeteksi.
6. Memuat `app/Core/Helpers.php` untuk fungsi global seperti `e()` (escape HTML) dan `normalize_category()`.

### `app/bootstrap-mcp.php` — khusus MCP

Sama seperti bootstrap web, **kecuali tidak memulai session**. Alasannya:

- Endpoint MCP diautentikasi dengan Bearer token, bukan cookie.
- Tanpa session, tidak ada cookie yang bisa dieksploitasi lewat CSRF.
- Request MCP tidak boleh "menempel" ke login browser pengguna.

### `config/app.php` — pusat konfigurasi

File ini:

1. Membaca `.env` baris demi baris (tanpa library) dan mengisi environment bila belum ada.
2. Menetapkan zona waktu `APP_TIMEZONE` (default `Asia/Jakarta`).
3. Mendukung `DATABASE_URL` (format URL) maupun `DB_*` terpisah.
4. Mengembalikan satu array besar berisi: `name`, `env`, `debug`, `url`, session, `db`, `gemini`, `coingecko`, `yahoo_finance`, `fx`, `upload_max_bytes`, `smtp`, dan `mcp`.

Setiap service menerima array `$config` ini lewat constructor. Tidak ada service yang membaca `.env` sendiri.

---

## 4. Lapisan `app/Core/`

| File | Tanggung jawab |
|---|---|
| `Auth.php` | Session, CSRF, cek role, audit log, login/logout. |
| `Database.php` | Singleton PDO PostgreSQL; `ATTR_EMULATE_PREPARES => true` agar transaksi tetap aman di connection pooler; error PDO diubah menjadi pesan aman. |
| `Request.php` | Membaca `action`, query string, `$_POST`, file upload, dan body JSON (`php://input`). |
| `Response.php` | Mengirim JSON, redirect, atau error; `Response::useToolMode(true)` dipakai MCP agar `Response::fail()` menjadi exception, bukan `exit`. |
| `Router.php` | Menyimpan peta `action => [Controller::class, method]` lalu memanggil controller. |
| `Validation.php` | Aturan validasi umum: panjang teks, angka, tanggal, dan sebagainya. |
| `View.php` | Merender file PHP di `app/Views/` dengan variabel yang diberikan. |
| `RateLimiter.php` | Membatasi percobaan login/reset berdasarkan IP dan email/akun. |
| `Helpers.php` | Fungsi global: `e()` untuk escape HTML, `normalize_category()` untuk menyeragamkan nama kategori. |

### Alur CSRF

- Setiap request non-GET di `public/api.php` memanggil `Auth::requireCsrf()`.
- Token dikirim browser lewat header `X-CSRF-Token`.
- Token disimpan di session dan juga ditulis ke `<meta name="csrf-token">` pada shell dashboard.
- Jika token salah/kedaluwarsa, server membalas **HTTP 419** dengan pesan "Token keamanan tidak valid".

---

## 5. Controller, Model, Service

### Controller (`app/Controllers/`)

Controller **tidak** menulis SQL. Tugasnya:

1. Memeriksa login dan role (`$this->requireAuth('user')`).
2. Membaca input (`$this->body()`, `$this->request->query()`).
3. Memanggil model/service.
4. Mengirim JSON atau merender view.

| Controller | Area |
|---|---|
| `AuthController` | Register, login, logout, profil, CSRF, lupa/reset password. |
| `PageController` | Halaman login dan shell dashboard. |
| `AppController` | Bootstrap awal dashboard sesuai role. |
| `AccountController` | Simpan/arsipkan akun kas. |
| `TransactionController` | Buat/ubah/hapus transaksi. |
| `BudgetController` | Simpan/salin anggaran. |
| `SavingController` | Target, setor, tarik, beli tabungan. |
| `DebtController` | Utang/piutang dan pembayaran. |
| `InvestmentController` | Harga kripto, saham, wallet, trade. |
| `NewsController` | Berita pasar. |
| `AiController` | Parse & konfirmasi draft Gemini. |
| `MonitorController` | Relasi pemantau, kode undangan, laporan, bukti. |
| `AdminController` | Data admin, suspend, audit laporan, unduh bukti. |
| `McpTokenController` | CRUD Personal Access Token lewat session. |
| `OAuthController` | Authorize, consent, token, register, revoke, metadata. |

### Model (`app/Models/`)

Model adalah satu-satunya lapisan yang menjalankan SQL. Prinsip penting:

- Setiap query data milik pengguna **selalu** menyertakan `id_pengguna = :user`. Ini mencegah satu pengguna membaca data pengguna lain hanya dengan mengganti ID di request.
- Operasi yang mengubah saldo (transaksi, transfer, tabungan, trade) memakai transaksi database (`BEGIN`/`COMMIT`) agar saldo dan catatan tidak pernah setengah jadi.
- Beberapa operasi memakai *soft delete* (`dibatalkan_pada`) agar riwayat tetap dapat diaudit.

| Model | Data |
|---|---|
| `AccountModel` | Akun/kas, saldo, saldo terkunci, total saldo. |
| `TransactionModel` | Transaksi, mutasi, total bulanan, daftar untuk MCP. |
| `BudgetModel` | Anggaran per kategori per bulan. |
| `SavingModel` | Target tabungan dan alokasi terkunci per akun. |
| `DebtModel` | Utang/piutang dan pembayaran. |
| `InvestmentModel` | Wallet, aset kripto/saham, trade, saldo on-chain. |
| `AiDraftModel` | Antrian draft AI (`draft_ai`). |
| `DashboardModel` | Angka ringkasan dashboard. |
| `MonitorModel` | Relasi pemilik–pemantau, undangan, laporan. |
| `AdminModel` | Statistik & tindakan admin. |
| `UserModel` | Pengguna, password, status. |
| `BaseModel` | Koneksi PDO bersama. |

### Service (`app/Services/`)

Service menangani dunia luar. Mereka tidak tahu tentang HTTP; mereka menerima input dan mengembalikan array.

- `YahooFinanceService` — harga saham & berita. Lihat [02](02-integrasi-yahoo-finance.md).
- `CryptoService` — harga CoinGecko & saldo on-chain. Lihat [03](03-integrasi-coingecko.md).
- `GeminiService` — ekstraksi teks/audio. Lihat [04](04-integrasi-gemini.md).
- `MailerService` — SMTP. Lihat [05](05-integrasi-smtp-email.md).

### View (`app/Views/`)

| File | Isi |
|---|---|
| `auth/index.php` | Halaman masuk & daftar. |
| `dashboard/app.php` | Shell SPA: sidebar, header, area `#app-content`, memuat CSS/JS. |
| `oauth/authorize.php` | Halaman login + consent OAuth untuk connector MCP. |

---

## 6. Routing API (`public/api.php`)

### Cara kerja

1. `Request::action()` membaca `?action=...`.
2. Jika method bukan GET, `Auth::requireCsrf()` dijalankan.
3. `Router::registerMap()` menerima peta action → controller.
4. `Router::dispatch()` membuat instance controller dan memanggil method-nya.
5. Jika action tidak dikenal: `404 {"ok":false,"message":"Endpoint tidak ditemukan."}`.
6. Exception tak tertangani dicatat ke log (tanpa argumen sensitif) dan klien hanya mendapat pesan umum.

### Peta action

| Grup | Action |
|---|---|
| Bootstrap | `app.bootstrap` |
| Autentikasi | `auth.csrf`, `auth.me`, `auth.register`, `auth.login`, `auth.logout`, `profile.update`, `auth.forgot_password`, `auth.reset_password` |
| Akun | `accounts.save`, `accounts.archive` |
| Transaksi | `transactions.create`, `transactions.update`, `transactions.delete` |
| Anggaran | `budgets.save`, `budgets.copy_previous` |
| Tabungan | `savings.save`, `savings.contribute`, `savings.withdraw`, `savings.purchase` |
| Utang/piutang | `debts.save`, `debts.payment` |
| MCP Token | `mcp.tokens.list`, `mcp.tokens.create`, `mcp.tokens.revoke` |
| AI | `ai.parse`, `ai.confirm`, `ai.cancel` |
| Investasi | `crypto.prices`, `investments.trade`, `market.stocks`, `market.stock.quotes`, `market.stock.quote`, `crypto.wallet.save`, `crypto.holding.save`, `crypto.trade` |
| Berita | `market.news` |
| Pemantau | `monitor.disconnect`, `monitor.code`, `monitor.code.regenerate`, `monitor.reports.mine`, `monitor.connect`, `monitor.overview` |
| Laporan | `reports.create`, `reports.evidence`, `reports.mine`, `reports.evidence_download` |
| Admin | `admin.data`, `admin.link_revoke`, `admin.suspend`, `admin.report_audit` |

### Contoh request lengkap

```http
POST /api.php?action=transactions.create HTTP/1.1
Host: domain-anda.com
Content-Type: application/json
X-CSRF-Token: <token dari meta csrf-token>
Cookie: cashflash_session=...

{
  "type": "expense",
  "amount": 25000,
  "account_id": 3,
  "category": "Makanan",
  "description": "Makan siang",
  "occurred_at": "2026-12-15"
}
```

Respons sukses selalu memiliki `"ok": true`. Respons gagal memiliki `"ok": false` dan `"message"` yang aman ditampilkan ke pengguna.

---

## 7. Frontend SPA

### File utama

| File | Peran |
|---|---|
| `public/assets/js/inti.js` | Framework UI: state global, format uang/tanggal, `api()`, modal, toast, navigasi per role, router hash. |
| `public/assets/js/app.js` | Orkestrator: memuat bootstrap, memilih modul sesuai hash, memasang event global. |
| `public/assets/js/user.js` | Semua halaman role `user`: dashboard, transaksi, akun, budget, tabungan, utang, kripto, saham. |
| `public/assets/js/news.js` | Halaman Berita Pasar. |
| `public/assets/js/app-asisten.js` | UI asisten AI (teks & voice note). |
| `public/assets/js/pemantau.js` | Halaman role `monitor`. |
| `public/assets/js/admin.js` | Halaman role `admin`. |
| `public/assets/js/auth.js` | Halaman login/daftar/reset password. |

### Alur render

```text
app.php memuat shell + inti.js + modul
        │
        ▼
hash berubah (#transactions, #news, ...)
        │
        ▼
inti.js memilih renderer dari peta modul
        │
        ▼
modul memanggil api('transactions.create', {...})
        │
        ▼
fetch('api.php?action=transactions.create', {X-CSRF-Token, credentials:'same-origin'})
        │
        ▼
JSON → render ulang bagian halaman
```

Fungsi `api()` di `inti.js`:

- Menambahkan header `X-CSRF-Token` secara otomatis.
- Mengirim JSON (atau `FormData` untuk upload audio/bukti).
- Memakai `credentials: 'same-origin'` agar cookie session ikut.
- Memiliki timeout default 45 detik dan pesan error yang ramah.
- Melempar error bila HTTP bukan 2xx atau `ok` bukan `true`.

### State dan navigasi

- `window.CashFlashState` menyimpan pengguna, role, halaman aktif, bahasa, data yang sudah dimuat, dan cache harga.
- Menu sidebar berbeda per role (`user`, `monitor`, `admin`).
- Judul halaman diambil dari `titles` di `inti.js` dan kamus i18n.
- Perpindahan halaman tidak memuat ulang dokumen; modul merender ulang `#app-content`.

---

## 8. Perjalanan satu request (contoh nyata)

Contoh: pengguna menekan **Simpan** pada form transaksi.

1. `user.js` mengumpulkan data form.
2. `api('transactions.create', { method:'POST', data:{...} })` mengirim request.
3. Web server menjalankan `public/api.php`.
4. `api.php` memeriksa CSRF.
5. `Router` memanggil `TransactionController::create()`.
6. Controller memanggil `requireAuth('user')`, membaca body, dan memvalidasi.
7. `TransactionModel::create()` membuka transaksi database, menyisipkan baris `transaksi`, dan menyesuaikan `akun.saldo`.
8. `Auth::auditLog()` mencatat aksi ke `log_aktivitas`.
9. Controller mengembalikan `{"ok":true,...}`.
10. `user.js` menampilkan toast dan memuat ulang data dashboard.

Jika langkah 7 gagal, seluruh transaksi database di-*rollback*: saldo tidak berubah dan tidak ada catatan setengah jadi.

---

## 9. Routing MCP dan OAuth

MCP memakai aturan rewrite karena klien mengharapkan URL bersih:

| URL bersih | File asli |
|---|---|
| `/mcp` | `public/mcp.php` |
| `/mcp-tokens` | `public/mcp-tokens.php` |
| `/oauth/authorize` | `public/oauth/authorize.php` |
| `/oauth/token` | `public/oauth/token.php` |
| `/oauth/register` | `public/oauth/register.php` |
| `/oauth/revoke` | `public/oauth/revoke.php` |
| `/oauth/metadata` | `public/oauth/metadata.php` |
| `/.well-known/oauth-authorization-server` | `public/oauth/metadata.php` |
| `/.well-known/oauth-protected-resource` | `public/oauth/metadata.php` |

Tiga tempat yang mengatur rewrite:

1. `.htaccess` root — untuk shared hosting yang document root-nya folder proyek.
2. `public/.htaccess` — untuk Apache yang document root-nya `public/`.
3. `public/router.php` — untuk PHP built-in server (`php -S`) dan PaaS. File ini mengembalikan `false` untuk path lain agar aset statis tetap dilayani.

`/mcp` adalah URL kanonik yang dipakai `MCP_BASE_URL`. `/mcp.php` tetap dilayani sebagai alias agar klien yang sudah terhubung tidak perlu diubah.

Detail MCP ada di [06 — Cara Kerja MCP](06-mcp-cara-kerja.md).

---

## 10. Di mana menambah fitur?

Tanpa mengubah kode sekarang, berikut peta konseptualnya:

| Kebutuhan | Tempat |
|---|---|
| Endpoint API baru | Tambahkan action di `public/api.php`, method di controller, lalu panggil model. |
| Halaman dashboard baru | Tambahkan judul di `inti.js`, item navigasi, renderer modul, dan cabang render. |
| Integrasi eksternal baru | Buat kelas di `app/Services/`, tambahkan konfigurasi di `config/app.php` dan `.env.example`. |
| Tool MCP baru | Tambahkan method di `app/Mcp/Tools/*`, daftarkan di `app/Mcp/ToolRegistry.php`, lalu uji `tools/list` dan `tools/call`. |
| Tabel database baru | Tambahkan migrasi idempoten di `database/migrations/` dan jalankan `php bin/migrate-mcp.php`. |

---

## 11. Checklist debugging routing

1. **404 "Endpoint tidak ditemukan"** → action salah ketik atau belum didaftarkan di `public/api.php`.
2. **419** → header `X-CSRF-Token` tidak dikirim atau session kedaluwarsa; muat ulang halaman.
3. **401** → belum login atau session cookie tidak terkirim (cek `APP_URL`, HTTPS, dan domain).
4. **403** → role tidak sesuai (misalnya `monitor` mencoba menulis).
5. **Halaman blank** → buka console browser; biasanya modul JS gagal dimuat atau renderer belum terdaftar.
6. **`/mcp` 404** → `mod_rewrite`/`AllowOverride` belum aktif, atau `public/router.php` tidak dipakai saat `php -S`. Jika `/mcp.php` masih berhasil, masalahnya pasti routing, bukan autentikasi.
7. **Aset CSS/JS 404 di subfolder** → cek `APP_URL` dan path relatif di shell dashboard.

---

Lanjutkan ke [02 — Integrasi Yahoo Finance](02-integrasi-yahoo-finance.md) untuk melihat contoh nyata service eksternal yang dipanggil dari controller.
