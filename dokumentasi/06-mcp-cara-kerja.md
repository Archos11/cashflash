# 06 — Cara Kerja MCP

**MCP (Model Context Protocol)** adalah protokol standar yang memungkinkan aplikasi AI memanggil "tool" milik aplikasi lain. Analogi sederhananya: MCP seperti **USB-C untuk tool AI**. Selama aplikasi AI mendukung MCP dan server menyediakan tool dengan deskripsi yang jelas, keduanya bisa terhubung tanpa integrasi khusus.

CashFlash menyediakan server MCP sendiri, ditulis dengan PHP native, tanpa SDK. Server ini mengekspos **24 tool** keuangan.

Dokumen ini menjelaskan arsitektur, routing, autentikasi, protokol, database, dan cara menambah tool. Referensi parameter tiap tool ada di [07 — Referensi Tool MCP](07-mcp-referensi-tool.md).

---

## 1. Dua transport

| Transport | Dipakai oleh | Cara kerja |
|---|---|---|
| **Streamable HTTP** | Claude.ai, ChatGPT Web, Gemini Developer Mode, Cursor remote, n8n, klien API | Klien mengirim JSON-RPC lewat `POST https://domain/mcp`. |
| **stdio** | Claude Desktop, Claude Code, Codex/ChatGPT Desktop, Gemini CLI/Antigravity, Cursor lokal | Klien menjalankan `php bin/mcp-stdio.php` sebagai proses anak, lalu bertukar JSON per baris lewat stdin/stdout. |

Transport HTTP+SSE lama **tidak** disediakan. `GET /mcp` sengaja membalas `405 Method Not Allowed` (alias `/mcp.php` berperilaku sama).

### Tiga skrip jembatan

| Skrip | Kapan dipakai |
|---|---|
| `bin/mcp-stdio.php` | Klien desktop yang bisa menjalankan proses PHP langsung. Tidak butuh server web. |
| `bin/mcp-http-bridge.php` | Klien desktop tetapi Anda ingin melewati server `php -S`/HTTP dengan PAT. |
| `bin/mcp-oauth-bridge.php` | Sama, tetapi login lewat browser dan token OAuth disimpan/di-refresh otomatis. |

Semua jalur memakai `JsonRpc`, `ToolRegistry`, dan `TokenGuard` yang sama. Tidak ada logika tool yang diduplikasi.

---

## 2. Peta file MCP

### Entry point & bootstrap

| File | Fungsi |
|---|---|
| `public/mcp.php` | Menerima request HTTP, membaca body maksimal 1 MiB + 1 byte, memanggil dispatcher, mengirim respons. |
| `app/bootstrap-mcp.php` | Config + autoloader + DB, **tanpa session**. |
| `public/mcp-tokens.php` | Halaman web pengelolaan PAT (session + CSRF). |
| `public/oauth/*.php` | authorize, token, register, revoke, metadata. |
| `public/router.php` | Rewrite untuk PHP built-in server. |

### Inti protokol

| File | Fungsi |
|---|---|
| `app/Mcp/JsonRpc.php` | Dispatcher JSON-RPC: validasi request, era protokol, session, tool call, error. |
| `app/Mcp/ToolRegistry.php` | Daftar 24 tool, JSON Schema, scope, normalisasi nama, invoke handler. |
| `app/Mcp/McpToolFailure.php` | Exception khusus agar kegagalan tool menjadi `isError`, bukan HTTP 500. |
| `app/Mcp/Tools/AccountTools.php` | Tool akun. |
| `app/Mcp/Tools/TransactionTools.php` | Tool transaksi. |
| `app/Mcp/Tools/BudgetTools.php` | Tool anggaran. |
| `app/Mcp/Tools/SavingTools.php` | Tool tabungan. |
| `app/Mcp/Tools/DebtTools.php` | Tool utang/piutang. |
| `app/Mcp/Tools/InvestmentTools.php` | Tool investasi. |
| `app/Mcp/Tools/SummaryTools.php` | Ringkasan & kategori. |

### Autentikasi

| File | Fungsi |
|---|---|
| `app/Mcp/Auth/TokenGuard.php` | Verifikasi Bearer, role/scope, audience binding, `WWW-Authenticate`. |
| `app/Mcp/Auth/TokenService.php` | Prefix token, hashing SHA-256, PKCE S256, validasi redirect URI. |
| `app/Mcp/Auth/OAuthServer.php` | Metadata, DCR, CIMD, authorization code, refresh rotation, revoke. |
| `app/Controllers/OAuthController.php` | Handler HTTP untuk authorize/consent/token/register/revoke/metadata. |
| `app/Views/oauth/authorize.php` | Halaman login + persetujuan. |
| `app/Controllers/McpTokenController.php` | List/create/revoke PAT lewat session. |

### HTTP helper

| File | Fungsi |
|---|---|
| `app/Mcp/Http/Responder.php` | Mengirim JSON/JSON-RPC/202/204 dan menghentikan request. |
| `app/Mcp/Http/SessionStore.php` | Sesi Streamable HTTP di tabel `mcp_sessions`. |
| `app/Mcp/Http/OAuthResponder.php` | Respons error OAuth + CORS. |
| `app/Mcp/Http/McpHttpException.php` | Exception yang membawa status HTTP, payload, dan header. |

### CLI, database, tes

| File | Fungsi |
|---|---|
| `bin/mcp-token.php` | Buat/list/cabut PAT dari terminal. |
| `bin/migrate-mcp.php` | Jalankan semua migrasi SQL idempoten. |
| `database/migrations/001_mcp.sql` | Lima tabel `mcp_*`. |
| `tests/test_mcp.php` | Self-check PKCE, token, registry, dispatcher (tanpa DB/jaringan). |
| `tests/test_mcp_quick.php` | Versi ringkas, tetapi saat ini gagal karena path bootstrap salah (lihat AUDIT). Gunakan `tests/test_mcp.php`. |
| `tests/mcp_smoke.php` | Smoke test HTTP end-to-end dengan PAT. |

---

## 3. Konfigurasi

```env
MCP_ENABLED=true
MCP_BASE_URL=https://domain-anda.com/mcp
MCP_ISSUER_URL=https://domain-anda.com
MCP_ACCESS_TOKEN_TTL=3600
MCP_REFRESH_TOKEN_TTL=2592000
MCP_DCR_ENABLED=true
MCP_CIMD_ENABLED=true
MCP_PAT_ENABLED=true
MCP_ALLOWED_ORIGINS=
```

| Variabel | Arti |
|---|---|
| `MCP_ENABLED` | Jika `false`, `public/mcp.php` dan stdio menolak berjalan. |
| `MCP_BASE_URL` | **Audience** token OAuth. Harus persis sama dengan URL yang didaftarkan klien. |
| `MCP_ISSUER_URL` | Issuer OAuth; dipakai di metadata dan `WWW-Authenticate`. |
| `MCP_ACCESS_TOKEN_TTL` | Umur access token (detik, default 3600). |
| `MCP_REFRESH_TOKEN_TTL` | Umur refresh token (detik, default 30 hari). |
| `MCP_DCR_ENABLED` | Mengaktifkan Dynamic Client Registration. |
| `MCP_CIMD_ENABLED` | Mengaktifkan Client ID Metadata Document (client_id berupa URL HTTPS). |
| `MCP_PAT_ENABLED` | Mengaktifkan pengelolaan PAT lewat dashboard/controller. |
| `MCP_ALLOWED_ORIGINS` | Daftar origin browser yang diizinkan, dipisah koma. |

### Audience binding

Token OAuth disimpan bersama kolom `resource`. Saat dipakai, `TokenGuard` membandingkan:

```text
resource token == MCP_BASE_URL
```

Jika berbeda (misalnya token diterbitkan untuk `http://localhost:8000/mcp` lalu dipakai di `https://domain.com/mcp`), token dianggap tidak valid. Ini melindungi dari token yang dipakai ulang di server lain. Akhiran `/mcp.php` dan `/mcp` dinormalkan ke bentuk kanonik sebelum dibandingkan, sehingga alias lama tetap diterima.

`MCP_BASE_URL` juga harus konsisten dengan `APP_URL`; jika tidak, cookie dan redirect OAuth bisa kacau.

---

## 4. Routing

| URL | File | Keterangan |
|---|---|---|
| `/mcp` | rewrite ke `public/mcp.php` | **Kanonik** (`MCP_BASE_URL`). Butuh `mod_rewrite` atau `public/router.php`. |
| `/mcp.php` | `public/mcp.php` | Alias lama, tetap dilayani agar klien yang sudah terhubung tidak putus. |
| `/.well-known/oauth-protected-resource` | `public/oauth/metadata.php` | RFC 9728. |
| `/.well-known/oauth-authorization-server` | `public/oauth/metadata.php` | RFC 8414. |
| `/oauth/authorize` | `public/oauth/authorize.php` | Login + consent. |
| `/oauth/token` | `public/oauth/token.php` | Tukar code/refresh. |
| `/oauth/register` | `public/oauth/register.php` | DCR. |
| `/oauth/revoke` | `public/oauth/revoke.php` | Revoke. |
| `/mcp-tokens` | `public/mcp-tokens.php` | Halaman PAT. |

Tiga lapisan rewrite:

1. `.htaccess` root — shared hosting dengan document root folder proyek.
2. `public/.htaccess` — Apache dengan document root `public/`.
3. `public/router.php` — PHP built-in server dan PaaS. Mengembalikan `false` untuk path lain agar aset statis tetap dilayani.

Jika `/mcp` 404, hampir pasti rewrite belum aktif (atau `public/router.php` tidak dipakai saat `php -S`). Jika `/mcp.php` masih berhasil, masalahnya pasti routing, bukan autentikasi.

---

## 5. Perjalanan satu request HTTP

```text
1. Klien POST /mcp
   Header: Authorization: Bearer cfl_...
           Content-Type: application/json
           Accept: application/json, text/event-stream
           MCP-Protocol-Version / Mcp-Method / Mcp-Name (era modern)

2. public/mcp.php
   ├─ cek MCP_ENABLED
   ├─ baca body maksimum 1 MiB + 1 byte
   └─ new JsonRpc(config, TokenGuard, ToolRegistry, SessionStore)

3. JsonRpc::handle()
   ├─ OPTIONS → 204 (preflight CORS)
   ├─ GET → 405 (tidak ada SSE)
   ├─ DELETE → hapus session → 204
   ├─ cek Accept
   ├─ cek Origin
   ├─ cek ukuran body
   ├─ decode JSON & validasi jsonrpc/method
   ├─ TokenGuard::authenticate()
   ├─ tentukan era protokol (handshake vs modern)
   ├─ validasi header/session
   └─ dispatch method

4. dispatch()
   ├─ notifications/* → 202 tanpa body
   ├─ ping → result {}
   ├─ server/discover → hanya era modern
   ├─ tools/list → daftar tool sesuai scope
   ├─ tools/call → validasi + jalankan
   └─ method lain → error -32601

5. Responder::emit()
   └─ kirim status, header, dan body JSON
```

---

## 6. Era protokol

CashFlash mendukung dua gaya protokol yang berbeda.

### 6.1 Era handshake: `2025-03-26`, `2025-06-18`, `2025-11-25`

Ciri: ada `initialize` dan `Mcp-Session-Id`.

1. Klien mengirim `initialize` dengan `params.protocolVersion`.
2. Server memilih versi yang didukung (fallback `2025-11-25` bila tidak dikenal).
3. Server membuat session di `mcp_sessions` dan mengembalikan header `Mcp-Session-Id`.
4. Klien mengirim `notifications/initialized`.
5. Semua request berikutnya **wajib** menyertakan `Mcp-Session-Id`.
6. `DELETE /mcp` dengan session yang valid menghapus session.

Detail session:

- ID mentah 48 karakter hex, yang disimpan `sha256(id)`.
- TTL 24 jam.
- Terikat pada `principal` (issuer + client/PAT + user). Session tidak bisa dipakai principal lain.
- Jika session tidak ada → `400 Mcp-Session-Id header required` atau `404 Session not found`.

### 6.2 Era stateless: `2026-07-28`

Ciri: tidak ada session dan tidak ada `initialize`.

Setiap request wajib membawa:

| Lokasi | Nilai |
|---|---|
| `params._meta["io.modelcontextprotocol/protocolVersion"]` | `"2026-07-28"` |
| Header `MCP-Protocol-Version` | `2026-07-28` (harus sama) |
| Header `Mcp-Method` | Nama method, mis. `tools/call` |
| Header `Mcp-Name` | Nama tool (wajib untuk `tools/call`) |

Aturan validasi:

- Kedua sinyal versi wajib ada dan **harus sama**; jika tidak → `-32020`.
- `Mcp-Method` harus ada dan cocok dengan `method` di body.
- `Mcp-Name` harus ada untuk `tools/call` dan cocok dengan `params.name` setelah normalisasi prefix.
- `initialize` tidak tersedia di era ini → error.
- `server/discover` hanya tersedia di era ini dan mengembalikan `supportedVersions: ["2026-07-28"]` plus identitas server di `_meta`.

Jika klien/proxy mempertahankan header versi tetapi menghapus metadata, request tetap dikenali sebagai modern dan gagal dengan pesan yang jelas, bukan disalahartikan sebagai handshake.

### 6.3 Kenapa `Accept` harus dua tipe?

Spesifikasi Streamable HTTP mengharuskan klien menerima `application/json` **dan** `text/event-stream`. CashFlash tidak mengirim SSE, tetapi tetap memvalidasi header agar kompatibel dengan perilaku klien standar.

- `Accept` kosong → dianggap boleh.
- `Accept: */*` → boleh.
- Harus memuat `application/json` dan `text/event-stream`; jika tidak → `406`.

---

## 7. Method JSON-RPC

| Method | Era | Hasil |
|---|---|---|
| `initialize` | handshake | `protocolVersion`, `capabilities.tools`, `serverInfo`, `instructions`, header session. |
| `notifications/initialized` | keduanya | `202 Accepted`, tanpa body. |
| `notifications/*` | keduanya | `202 Accepted`, tanpa body. |
| `ping` | keduanya | `{ "result": {} }`. |
| `tools/list` | keduanya | Tool yang scope-nya dimiliki principal. |
| `tools/call` | keduanya | Menjalankan tool. |
| `server/discover` | modern | Versi, capabilities, `_meta` server info. |
| `DELETE` (HTTP) | handshake | Hapus session, `204`. |
| `GET` (HTTP) | — | `405`, `Allow: POST, DELETE`. |

`serverInfo` berisi:

```json
{ "name": "CashFlash MCP", "version": "1.0.0" }
```

Nama diambil dari `APP_NAME + " MCP"`.

`instructions` yang dikirim ke klien:

> Use list_accounts and list_categories before writing financial data. All amounts are IDR.

---

## 8. Autentikasi Bearer

### 8.1 Prefix token

| Prefix | Jenis |
|---|---|
| `cfl_` | Personal Access Token (baru). |
| `kfl_` | PAT lama (kompatibilitas KasFlow). |
| `cflo_` | OAuth access token. |
| `cflr_` | OAuth refresh token. |
| `cflc_` | OAuth client ID. |
| `cfls_` | OAuth client secret. |

Token dibuat dari 32 byte acak, di-encode base64url. Yang disimpan di database hanya **SHA-256 hash**. Token mentah hanya ditampilkan sekali saat dibuat.

### 8.2 Alur `TokenGuard::authenticate()`

```text
Authorization: Bearer <token>
        │
        ├─ tidak ada / bukan Bearer → 401 invalid_token
        ├─ hash SHA-256
        ├─ tebak jalur berdasarkan prefix (PAT vs OAuth)
        ├─ query tabel yang sesuai (revoked_at NULL, belum kedaluwarsa)
        ├─ jika tidak ketemu → coba tabel lain (kompatibilitas token lama)
        ├─ cek user ada & status "active"
        ├─ sesuaikan scope dengan role:
        │     user    → scope token
        │     monitor → hanya finance:read
        │     admin   → tidak ada scope keuangan
        ├─ update last_used_at (kegagalan tidak menggagalkan request)
        └─ principal = issuer | client_id/PAT | user_id
```

Catatan penting:

- **Cookie session diabaikan.** Tidak ada CSRF karena tidak ada cookie.
- `WWW-Authenticate` selalu disertakan pada 401/403 agar klien MCP otomatis memulai OAuth.
- `insufficient_scope` menyertakan `scope` yang dibutuhkan.
- Token OAuth wajib lolos audience binding (`resource == MCP_BASE_URL`).

### 8.3 Personal Access Token

Membuat lewat CLI:

```bash
php bin/mcp-token.php create email@anda.com "Claude Desktop" "finance:read finance:write" 365
```

Membuat lewat dashboard:

- Buka `/mcp-tokens.php` (login sebagai `user`).
- Isi label, scope, masa berlaku.
- Token mentah ditampilkan sekali; salin dan simpan aman.

Mencabut:

```bash
php bin/mcp-token.php list email@anda.com
php bin/mcp-token.php revoke cfl_ab12cd34
```

Atau lewat action `mcp.tokens.revoke` (session + CSRF).

Saran: satu token per klien agar bisa dicabut terpisah.

### 8.4 OAuth 2.1 + PKCE

Alur untuk connector web:

```text
1. Klien memanggil /mcp tanpa token
   → 401 + WWW-Authenticate: resource_metadata=".../.well-known/oauth-protected-resource"

2. Klien membaca metadata resource:
   resource, authorization_servers, scopes_supported, bearer_methods_supported

3. Klien membaca metadata authorization server:
   authorization_endpoint, token_endpoint, registration_endpoint,
   grant_types, PKCE S256, scopes, token auth methods

4. Klien mendaftar:
   - DCR: POST /oauth/register.php (redirect_uris wajib, HTTPS atau loopback)
   - CIMD: client_id berupa URL HTTPS yang menyediakan metadata JSON
   - atau client manual yang sudah terdaftar

5. Klien membuka /oauth/authorize.php?...&code_challenge=...&code_challenge_method=S256
   → halaman login CashFlash + consent

6. Pengguna login & menyetujui scope
   → server membuat authorization code (hash disimpan, TTL 10 menit)
   → redirect ke redirect_uri dengan ?code=...&iss=...

7. Klien POST /oauth/token.php
   grant_type=authorization_code, code, redirect_uri, code_verifier, client_id
   → server verifikasi PKCE SHA-256, redirect URI persis, client
   → access token + refresh token (rotasi)

8. Klien memakai access token:
   Authorization: Bearer cflo_...
```

Aturan OAuth yang diterapkan:

| Aturan | Implementasi |
|---|---|
| PKCE wajib | `code_challenge_method` harus `S256`; verifier 43–128 karakter. |
| Redirect URI | Dicocokkan **persis** dengan yang terdaftar. |
| HTTPS | Redirect `https` bebas; `http` hanya `localhost`, `127.0.0.1`, `::1`. |
| Code sekali pakai | `used_at` diisi dalam transaksi yang sama dengan penerbitan token. |
| Refresh rotation | Refresh lama dicabut, token baru diterbitkan dalam satu transaksi. |
| Audience | `resource` harus sama dengan `MCP_BASE_URL`. |
| Client auth | `none`, `client_secret_post`, atau `client_secret_basic`. |
| Scope | Diminta klien, difilter sesuai role pengguna. |
| CIMD | Hanya URL HTTPS; host harus resolve ke IP publik; metadata maks. 64 KiB; tanpa redirect; TLS diverifikasi. |

### 8.5 Scope dan role

| Role | Scope efektif |
|---|---|
| `user` | Sesuai token: `finance:read`, `finance:write`. |
| `monitor` | Hanya `finance:read`, walaupun token meminta write. |
| `admin` | Tidak ada scope keuangan. |

`tools/list` menyaring tool berdasarkan scope, sehingga klien `monitor` tidak melihat tool tulis.

---

## 9. Tool system

### 9.1 Definisi tool

Setiap tool di `ToolRegistry` memiliki:

```php
[
  'name' => 'create_transaction',
  'description' => '...',
  'scope' => 'finance:write',
  'handler' => [TransactionTools::class, 'createTransaction'],
  'inputSchema' => [
    'type' => 'object',
    'properties' => [ ... ],
    'required' => [ ... ],
    'additionalProperties' => false,
  ],
]
```

`dry_run` otomatis ditambahkan ke setiap schema.

### 9.2 Validasi argumen

Sebelum handler dipanggil, `JsonRpc::validateArguments()` memeriksa:

- field wajib ada,
- tidak ada field tambahan (`additionalProperties: false`),
- tipe (`string`, `number`, `integer`, `boolean`, `array`, `object`),
- `enum`,
- `minLength` / `maxLength`,
- `pattern` (regex),
- `minimum` / `maximum` / `exclusiveMinimum`.

Jika gagal → `-32602` dengan pesan spesifik, misalnya:

```text
Missing required argument: amount
Argument account_id must be integer.
Argument occurred_at has an invalid format.
Unknown argument: foo
```

Validasi ini mencegah klien mentah mengirim data yang tidak sesuai schema, walaupun SDK-nya tidak memvalidasi.

### 9.3 `dry_run`

```json
{ "name": "create_transaction", "arguments": { ..., "dry_run": true } }
```

Yang terjadi:

- Argumen tetap divalidasi terhadap schema.
- `dry_run` dihapus dari argumen.
- Tidak ada penulisan database, tidak ada audit `mcp.tool_call`.
- Respons berisi argumen yang sudah dibersihkan dan pesan bahwa aturan domain/DB belum dicek.

`dry_run` **bukan** simulasi hasil dan bukan validasi saldo/nama unik. Ia hanya memastikan bentuk argumen benar.

### 9.4 Eksekusi dan error

Saat tool dijalankan:

1. `Auth::auditLog(user, 'mcp.tool_call', ...)` dicatat (tool, client, kind, scopes).
2. `Response::useToolMode(true)` diaktifkan agar `Response::fail()` di model menjadi `McpToolFailure`, bukan `exit`.
3. Handler dipanggil.
4. `McpToolFailure` → `{error, status}` dengan `isError=true`.
5. `PDOException` kode `23505` (unique violation) → pesan ramah "nama sudah ada" + status 409.
6. Exception lain → pesan umum + `isError=true`; detail masuk log.
7. `Response::useToolMode(false)` selalu dipulihkan.

Respons tool:

```json
{
  "content": [{ "type": "text", "text": "{\"transaction\":{...}}" }],
  "structuredContent": { "transaction": { ... } },
  "isError": false
}
```

`content[0].text` adalah JSON string agar kompatibel dengan klien yang hanya membaca teks; `structuredContent` untuk klien modern.

### 9.5 Normalisasi nama tool

Klien kadang mengirim nama berprefix, misalnya:

```text
cashflash:set_budget
mcp__cashflash__set_budget
kasflow.set_budget
```

`ToolRegistry::normalizeName()` menghapus prefix `kasflow`/`cashflash` sehingga tetap menemukan `set_budget`. Ini menjaga konfigurasi lama setelah rebranding.

---

## 10. Database MCP

Dibuat oleh `database/migrations/001_mcp.sql`.

### `mcp_oauth_clients`

| Kolom | Arti |
|---|---|
| `client_id` | ID klien (`cflc_...` atau URL CIMD). |
| `client_secret_hash` | Hash password client (jika ada). |
| `client_name` | Nama tampilan. |
| `client_type` | `dcr`, `cimd`, `pre`. |
| `redirect_uris` | Array JSON redirect yang diizinkan. |
| `grant_types`, `response_types` | Kemampuan klien. |
| `token_endpoint_auth_method` | `none`, `client_secret_post`, `client_secret_basic`. |

### `mcp_oauth_codes`

Menyimpan authorization code yang sudah di-hash, client, user, redirect, scope, PKCE challenge, resource, expiry 10 menit, dan `used_at`.

### `mcp_oauth_tokens`

Menyimpan access token hash, refresh hash, client, user, scope, resource, expiry access/refresh, `revoked_at`, `last_used_at`.

### `mcp_personal_tokens`

Menyimpan hash PAT, prefix tampilan, label, user, scope, expiry, `revoked_at`, `last_used_at`.

### `mcp_sessions`

Menyimpan hash session, user, client, scope, principal, expiry 24 jam.

Semua token/code/session disimpan sebagai hash. Membaca tabel tidak langsung memberi token yang bisa dipakai.

---

## 11. Konektor

### 11.1 Remote HTTP (Claude.ai, ChatGPT Web, Gemini)

Daftarkan URL:

```text
https://domain-anda.com/mcp
```

Pilih autentikasi OAuth. Untuk ChatGPT/Gemini, DCR biasanya otomatis. Jika memakai client manual, daftarkan callback yang diminta aplikasi.

Syarat:

- HTTPS publik, port 443.
- Sertifikat valid.
- Server dapat dijangkau dari internet.
- `MCP_BASE_URL` sama dengan URL yang didaftarkan.

### 11.2 Claude Desktop / klien stdio

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash-mcp/bin/mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_...." }
    }
  }
}
```

Tidak perlu server web. Proses PHP membaca token dari environment, lalu berbicara JSON per baris.

### 11.3 Bridge HTTP dengan PAT

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash-mcp/bin/mcp-http-bridge.php"],
      "env": {
        "MCP_URL": "http://127.0.0.1:8000/mcp",
        "MCP_TOKEN": "cfl_...."
      }
    }
  }
}
```

Berguna saat server `php -S` sudah berjalan dan Anda ingin klien desktop tetap memakai transport stdio.

### 11.4 Bridge HTTP dengan OAuth

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "php",
      "args": ["C:/path/ke/cashflash-mcp/bin/mcp-oauth-bridge.php"],
      "env": {
        "MCP_URL": "http://127.0.0.1:8000/mcp",
        "MCP_ISSUER": "http://127.0.0.1:8000",
        "MCP_TOKEN_FILE": "C:/path/ke/cashflash-mcp/storage/private/mcp/claude-desktop-oauth.json"
      }
    }
  }
}
```

Saat pertama dijalankan, browser terbuka untuk login + consent. Token disimpan di `MCP_TOKEN_FILE` dan di-refresh otomatis. Untuk mengganti akun, hapus file token lalu restart klien.

Panduan langkah demi langkah per aplikasi ada di [panduan-konektor.md](panduan-konektor.md).

---

## 12. CORS dan keamanan HTTP

- `OPTIONS` → `204` dengan header CORS.
- Origin yang diizinkan = `APP_URL` sendiri + `MCP_ALLOWED_ORIGINS`.
- Origin asing yang mengirim header `Origin` → `403 Origin tidak diizinkan.`
- Header yang diizinkan: `Accept`, `Authorization`, `Content-Type`, `Last-Event-ID`, `MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name`, `Mcp-Session-Id`, dan `Mcp-Param-*` yang sintaksisnya valid.
- `Access-Control-Expose-Headers`: `Mcp-Session-Id`, `WWW-Authenticate`, `Retry-After`.
- Body maksimum 1 MiB; pembacaan hanya 1 byte di atas batas untuk menghindari memory exhaustion.
- `Cache-Control: no-store, private` pada respons.
- Tidak ada cookie, tidak ada CSRF.
- Token mentah tidak pernah ditulis ke log audit.

---

## 13. Tabel error

| Kode JSON-RPC | HTTP | Arti |
|---|---|---|
| `-32700` | 400 | Body bukan JSON objek yang valid. |
| `-32600` | 400/403/405/406/413 | Request tidak valid: `jsonrpc` salah, method kosong, Origin/ Accept/body/header bermasalah. |
| `-32601` | 404 (atau 400 untuk `initialize` modern) | Method tidak dikenal. |
| `-32602` | 400/404 | Argumen tidak valid, atau tool tidak dikenal. |
| `-32603` | 500 | Kesalahan internal. |
| `-32020` | 400 | Versi header vs metadata tidak cocok, `Mcp-Method`/`Mcp-Name` tidak cocok. |
| `-32022` | 400 | Versi protokol tidak didukung. |

Error autentikasi dari `TokenGuard` **bukan** JSON-RPC; bentuknya OAuth:

```json
{
  "error": "invalid_token",
  "error_description": "Bearer token diperlukan untuk mengakses MCP."
}
```

dengan header:

```http
WWW-Authenticate: Bearer resource_metadata="https://domain/.well-known/oauth-protected-resource", scope="finance:read finance:write"
```

---

## 14. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `401 invalid_token` | Token salah, kedaluwarsa, dicabut, atau `MCP_BASE_URL` berbeda | Buat token baru; pastikan URL sama persis. |
| `401` hanya di connector cloud | Server tidak dapat diakses dari internet / port bukan 443 / TLS invalid | Deploy HTTPS publik atau gunakan tunnel. |
| `403 insufficient_scope` | Token read-only atau role `monitor` | Login ulang dan setujui `finance:write`; monitor memang read-only. |
| `403 Origin tidak diizinkan` | Origin browser tidak ada di allowlist | Tambahkan ke `MCP_ALLOWED_ORIGINS`, restart. |
| `400 Mcp-Session-Id header required` | Belum `initialize` atau era salah | Kirim `initialize` dulu, atau gunakan era `2026-07-28`. |
| `404 Session not found` | Session kedaluwarsa/terhapus | Ulangi `initialize`. |
| `406 Not Acceptable` | `Accept` tidak memuat kedua tipe | Kirim `Accept: application/json, text/event-stream`. |
| `413` | Body > 1 MiB | Kirim payload lebih kecil. |
| `-32020` | Header versi/metadata tidak sama, atau `Mcp-Method`/`Mcp-Name` salah | Samakan nilai header dengan body. |
| `Unknown tool` | Nama salah atau prefix tidak dikenal | Panggil `tools/list`; server menormalkan prefix `cashflash`/`kasflow`. |
| `initialize is not available...` | Klien memakai era modern tetapi mengirim `initialize` | Gunakan `server/discover` + `tools/list` tanpa session. |
| Connector tidak menemukan tool | Scope tidak cocok | Cek `tools/list`; token `monitor` hanya melihat tool read. |
| `php -S` mati = koneksi mati | Mode HTTP membutuhkan server | Gunakan `mcp-stdio.php` untuk klien desktop. |

---

## 15. Menambah tool baru (konsep)

1. Tambahkan method publik di kelas `app/Mcp/Tools/*`. Signature:

```php
public function myTool(int $userId, array $args, array $config): array
```

2. Gunakan model yang sudah ada; jangan menulis SQL di kelas tool.
3. Tambahkan definisi di `ToolRegistry::all()`:

```php
$def(
    'my_tool',
    'Deskripsi singkat untuk AI.',
    $read,                       // atau $write
    MyTools::class,
    'myTool',
    [ 'id' => $id ],
    ['id']
);
```

4. Tambahkan tes di `tests/test_mcp.php` bila logikanya bisa diuji tanpa DB.
5. Uji:

```bash
php tests/test_mcp.php
```

6. Uji HTTP dengan `tests/mcp_smoke.php` atau klien MCP:

```json
{ "jsonrpc": "2.0", "id": 1, "method": "tools/list" }
```

7. Pastikan `verify_static.php` masih lolos (autoload + lint).

Tool tulis harus memakai `dry_run` dan validasi schema yang ketat. Jangan menambahkan field rahasia ke deskripsi.

---

## 16. Pengujian cepat

```bash
# Logika MCP tanpa DB
php tests/test_mcp.php
# Catatan: tests/test_mcp_quick.php saat ini gagal karena require path salah.

# Migrasi tabel MCP
php bin/migrate-mcp.php

# Smoke test endpoint (server harus hidup)
MCP_TEST_URL=https://domain-anda.com/mcp \
MCP_TEST_TOKEN=cfl_xxx \
php tests/mcp_smoke.php
```

Cek manual dengan `curl`:

```bash
curl -i https://domain-anda.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'
```

Tanpa token, respons harus `401` dengan `WWW-Authenticate`. Dengan token yang salah, juga `401`. Dengan token benar, respons memuat `Mcp-Session-Id`.

---

Lanjutkan ke [07 — Referensi Tool MCP](07-mcp-referensi-tool.md) untuk daftar parameter dan contoh setiap tool.
