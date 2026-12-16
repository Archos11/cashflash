# Panduan Koneksi MCP CashFlash — Claude, ChatGPT, Gemini & Agent

Diperbarui: 15 Desember 2026

Dokumen ini menjelaskan cara menghubungkan server MCP CashFlash ke aplikasi chat, desktop, dan agent coding. Ada dua jalur utama:

- **Lokal (stdio)** — Claude Desktop / ChatGPT Desktop / Codex / Antigravity menjalankan `bin/mcp-stdio.php` sebagai proses anak. Tidak perlu server web menyala, tidak perlu URL publik.
- **Remote (Streamable HTTP + OAuth)** — Claude.ai, ChatGPT Web, dan Gemini Apps terhubung ke `https://domain-anda.com/mcp`. Wajib HTTPS publik di port 443.

> Dokumen terkait: [06 — Cara Kerja MCP](06-mcp-cara-kerja.md) untuk protokol/autentikasi, [07 — Referensi Tool MCP](07-mcp-referensi-tool.md) untuk parameter tool, dan [08 — Deployment](08-deployment-dan-operasional.md) untuk menyiapkan server.

---

## 0. Ringkasan cepat

### Endpoint deployment

Ganti `domain-anda.com` dengan domain deployment Anda:

- MCP endpoint: `https://domain-anda.com/mcp`
- OAuth issuer: `https://domain-anda.com`
- Claude dan ChatGPT Web: daftarkan URL MCP di atas, pilih OAuth, lalu login ke CashFlash dan setujui scope yang diminta.
- Agent/klien yang memakai Bearer token: buat Personal Access Token dari halaman `/mcp-tokens.php`, lalu gunakan header `Authorization: Bearer <token>`.

| Aplikasi | Mode yang disarankan | Butuh HTTPS publik? |
|---|---|---|
| **Claude Desktop** (Windows/macOS) | Lokal `stdio` lewat `claude_desktop_config.json` | Tidak |
| **Claude.ai / Claude Desktop remote connector** | Remote HTTP + OAuth | Ya |
| **Claude Code** | Lokal `stdio` atau remote HTTP | Tergantung mode |
| **ChatGPT Web** (Business/Enterprise/Edu) | Remote HTTP + OAuth, atau Secure MCP Tunnel | Ya (atau tunnel) |
| **ChatGPT Desktop / Codex** | Lokal `stdio` di `config.toml` | Tidak |
| **Gemini Apps Developer Mode** | Remote HTTP + OAuth | Ya |
| **Antigravity App/CLI/IDE** | Lokal `stdio` atau remote HTTP | Tidak / Ya |
| **Gemini CLI** (bila masih tersedia) | Lokal `stdio` di `settings.json` | Tidak |
| **Cursor / VS Code / Windsurf / Cline** | Lokal `stdio` atau remote HTTP | Tidak / Ya |
| **n8n / LangChain / HTTP client** | Remote HTTP + PAT atau OAuth | Ya |

> **Paling mudah untuk klien desktop:** gunakan mode `stdio` lewat `bin/mcp-stdio.php`. Lihat bagian 3.1.

---

## 1. Fakta penting yang harus konsisten

| Item | Nilai |
|---|---|
| Endpoint remote | `https://domain-anda.com/mcp` (kanonik; `/mcp.php` tetap berfungsi sebagai alias) |
| Endpoint lokal | `http://127.0.0.1:8000/mcp` |
| Transport | Streamable HTTP (JSON-RPC 2.0) + adapter stdio |
| Protokol | `2025-03-26`, `2025-06-18`, `2025-11-25` (handshake + `Mcp-Session-Id`) dan `2026-07-28` (stateless) |
| Autentikasi web | OAuth 2.1 + PKCE `S256` (CIMD / DCR / client manual) |
| Autentikasi CLI/API | Personal Access Token (PAT), `Authorization: Bearer cfl_...` |
| Scope | `finance:read`, `finance:write` |
| Mata uang | Semua nominal dalam IDR |
| Format PAT | `cfl_` (baru) — token lama `kfl_` tetap diterima |

### Audience binding

`MCP_BASE_URL` di `.env` harus **persis sama** dengan URL yang didaftarkan di klien, termasuk skema, host, port, dan path. Token OAuth diikat ke URL ini. `localhost` dan `127.0.0.1` dianggap dua resource berbeda. Akhiran `/mcp.php` dan `/mcp` dinormalkan ke bentuk kanonik, jadi klien lama yang masih memakai `/mcp.php` tetap diterima.

```env
APP_URL=https://domain-anda.com
MCP_BASE_URL=https://domain-anda.com/mcp
MCP_ISSUER_URL=https://domain-anda.com
```

Setelah mengubah ketiganya, **restart PHP/Apache** dan lakukan ulang autentikasi OAuth.

### Syarat connector cloud (Claude.ai, ChatGPT Web, Gemini)

- URL harus **HTTPS publik**, bukan `localhost`, bukan IP privat, bukan di balik VPN.
- Port harus **443** (Claude menolak port kustom seperti `:8443`).
- Server harus bisa dijangkau dari internet oleh server aplikasi tersebut, bukan hanya dari komputer Anda.
- Sertifikat TLS harus valid (bukan self-signed).

---

## 2. Menyiapkan endpoint publik (untuk connector cloud)

### Opsi A — Deploy permanen (disarankan)

Ikuti [08 — Deployment & Operasional](08-deployment-dan-operasional.md). Pastikan `APP_URL`, `MCP_BASE_URL`, dan `MCP_ISSUER_URL` memakai domain HTTPS final.

### Opsi B — Tunnel sementara untuk uji coba

Contoh dengan Cloudflare Tunnel (butuh `cloudflared`):

```powershell
# Terminal 1 — server aplikasi
php -S 127.0.0.1:8000 -t public public/router.php

# Terminal 2 — tunnel HTTPS publik
cloudflared tunnel --url http://127.0.0.1:8000
```

Salin URL yang diberikan (mis. `https://acak-acak.trycloudflare.com`), lalu ubah `.env`:

```env
APP_URL=https://acak-acak.trycloudflare.com
MCP_BASE_URL=https://acak-acak.trycloudflare.com/mcp
MCP_ISSUER_URL=https://acak-acak.trycloudflare.com
```

Restart `php -S` dengan `public/router.php`, lalu daftarkan `https://acak-acak.trycloudflare.com/mcp` di aplikasi tujuan.

> URL `trycloudflare.com` berubah setiap kali tunnel dijalankan. Setiap perubahan URL membatalkan audience token OAuth lama, jadi connector harus didaftarkan/di-autentikasi ulang. Untuk pemakaian rutin, pakai domain tetap.

---

## 3. Claude

### 3.1 Claude Desktop lokal — mode stdio

Claude Desktop membaca server MCP lokal dari `claude_desktop_config.json`. Lokasi umum:

```text
%APPDATA%\Claude\claude_desktop_config.json
```

Instalasi Microsoft Store/portable kadang memakai lokasi lain, misalnya:

```text
%LOCALAPPDATA%\Claude-Data\<id>\claude_desktop_config.json
```

Gunakan menu **Settings → Developer → Edit Config** bila tersedia, atau cari file yang benar-benar dibuka aplikasi.

Contoh entri (ganti path sesuai komputer Anda):

```json
{
  "mcpServers": {
    "CashFlash": {
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": [
        "C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"
      ],
      "env": {
        "MCP_TOKEN": "cfl_..."
      }
    }
  }
}
```

Buat token lebih dulu:

```powershell
php bin/mcp-token.php create email@anda.com "Claude Desktop" "finance:read finance:write" 365
```

Catatan:

- Token mentah hanya tampil sekali. Simpan di config dan jangan commit/screenshot/chat publik.
- Server berjalan langsung sebagai proses `php.exe`; **tidak perlu** menjalankan `php -S`.
- Backup config lama sebelum mengedit.

**Cara mengaktifkan:**

1. Tutup Claude Desktop sepenuhnya. Menutup jendela saja tidak cukup — klik kanan ikon Claude di system tray → **Quit**, atau akhiri proses `claude-desktop.exe`.
2. Buka lagi Claude Desktop.
3. Mulai percakapan baru, lalu buka menu tools/connectors di kotak pesan dan cari **CashFlash**. Lokasi menu bisa berbeda antar versi; cari label "MCP", ikon tools, atau "Connectors".
4. Minta Claude memanggil `get_financial_summary` untuk memastikan koneksi.

**Verifikasi tanpa Claude Desktop** (jalankan di PowerShell):

```powershell
$env:MCP_TOKEN = "cfl_..."   # token yang ada di config
'{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"cek","version":"1.0"}}}',
'{"jsonrpc":"2.0","id":2,"method":"tools/list"}' |
  & 'C:\path\ke\php\php.exe' 'C:\path\ke\cashflash-mcp\bin\mcp-stdio.php'
```

Harus muncul `CashFlash MCP` dan **24 tool** tanpa pesan error.

**Mengganti token / akun:**

```powershell
# Buat token baru
php bin/mcp-token.php create email@anda.com "Claude Desktop" "finance:read finance:write" 365

# Lihat dan cabut token (revoke memakai 12 karakter prefix, termasuk cfl_)
php bin/mcp-token.php list email@anda.com
php bin/mcp-token.php revoke cfl_xxxxxxxx
```

Ganti nilai `MCP_TOKEN` di config, lalu restart Claude Desktop.

**Varian koneksi lain (opsional):**

| Kebutuhan | Script | Env |
|---|---|---|
| Tanpa server HTTP | `bin/mcp-stdio.php` | `MCP_TOKEN` |
| Server `php -S` + PAT | `bin/mcp-http-bridge.php` | `MCP_URL`, `MCP_TOKEN` |
| Server `php -S` + OAuth dinamis | `bin/mcp-oauth-bridge.php` | `MCP_URL`, `MCP_ISSUER`, `MCP_TOKEN_FILE` |

### 3.2 Claude.ai / Claude Desktop remote connector

Berlaku untuk Claude, Cowork, dan Claude Desktop pada paket Free (maksimal 1 connector), Pro, Max, Ultra, Team, dan Enterprise.

1. Deploy CashFlash di HTTPS publik (bagian 2).
2. Buka **Customize → Connectors** (atau `https://claude.ai/customize/connectors`).
3. Klik **+ Add → Add custom connector**.
4. Isi:
   - Name: `CashFlash`
   - URL: `https://domain-anda.com/mcp`
5. Pada **Sign-in method**, pilih **OAuth**. Claude biasanya mendeteksi otomatis; biarkan **Automatic registration (DCR)** atau **Claude's OAuth client (CIMD)** selama server mendukungnya.
6. Klik **Add**, lalu **Connect**. Login ke CashFlash dan setujui `finance:read` + `finance:write`.
7. Dalam percakapan, klik **+ → Connectors** untuk mengaktifkan CashFlash pada percakapan itu.

Catatan penting:

- Koneksi berasal dari **cloud Anthropic**, bukan dari komputer Anda. `localhost` tidak akan pernah bisa dipakai di menu ini; gunakan tunnel/deploy.
- Callback OAuth Claude: `https://claude.ai/api/mcp/auth_callback` (hanya perlu didaftarkan manual bila memakai OAuth client sendiri, bukan DCR/CIMD).
- Research/Advanced Research tidak bisa memanggil tool dari MCP lokal.

### 3.3 Claude Code

Remote OAuth:

```bash
claude mcp add --transport http cashflash https://domain-anda.com/mcp
claude mcp list
```

Di dalam sesi, jalankan `/mcp`, pilih `cashflash`, lalu **Authenticate**.

Lokal stdio — buat `.mcp.json` di root proyek:

```json
{
  "mcpServers": {
    "cashflash": {
      "type": "stdio",
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": ["C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_..." }
    }
  }
}
```

Untuk memakai di semua proyek, tambahkan dengan scope user atau salin entri ke `~/.claude.json` bagian `mcpServers` tingkat atas.

---

## 4. ChatGPT

### 4.1 ChatGPT Web — custom MCP server

Ketersediaan mengikuti paket/workspace. Dokumentasi OpenAI (Desember 2026) menyebut custom MCP server tersedia untuk **ChatGPT Business, Enterprise, dan Edu di web**; sebagian akun juga masih melihat alur **Developer Mode/Plugins** untuk pengujian. Custom connector tidak tersedia di aplikasi mobile.

1. Deploy CashFlash di HTTPS publik (bagian 2), atau siapkan **Secure MCP Tunnel** bila server berjalan lokal/privat.
2. Buka `https://chatgpt.com/plugins`.
3. Klik tombol **+**, lalu **Add custom MCP server**.
4. Isi nama `CashFlash` dan deskripsi singkat (mis. "Kelola akun, transaksi, anggaran, tabungan, utang, dan investasi").
5. Pada **Connection**, masukkan `https://domain-anda.com/mcp` — atau pilih **Tunnel** dan pilih tunnel yang tersedia.
6. Konfigurasi autentikasi **OAuth**. Server CashFlash mendukung discovery, DCR, dan PKCE, jadi tidak perlu client ID manual.
7. Centang pernyataan risiko, klik **Create as a plugin**, lalu selesaikan **Connect** dan setujui scope.
8. Periksa tool yang ditemukan, lalu mulai percakapan baru dan ketik `@` untuk memilih plugin CashFlash.

Jika memakai OAuth, penyedia harus menerbitkan refresh token agar koneksi tidak putus saat access token kedaluwarsa. CashFlash sudah menyediakan refresh token dan rotasi.

### 4.2 ChatGPT Desktop / Codex — lokal stdio

Aplikasi ChatGPT Desktop (berbasis Codex) berbagi konfigurasi MCP dengan Codex CLI dan ekstensi IDE.

Lewat UI:

1. **Settings → MCP servers → Add server**.
2. Pilih **STDIO**.
3. Name: `CashFlash`
4. Command: `C:\path\ke\php\php.exe`
5. Args: `C:\path\ke\cashflash-mcp\bin\mcp-stdio.php`
6. Env: `MCP_TOKEN=cfl_...`
7. **Save → Restart**, lalu ketik `/mcp` di kotak pesan.

Lewat `~/.codex/config.toml`:

```toml
[mcp_servers.cashflash]
command = 'C:\path\ke\php\php.exe'
args = ['C:\path\ke\cashflash-mcp\bin\mcp-stdio.php']
env = { MCP_TOKEN = 'cfl_...' }
```

Remote HTTP:

```toml
[mcp_servers.cashflash]
url = 'https://domain-anda.com/mcp'
```

Lalu jalankan `codex mcp login cashflash` untuk OAuth, atau isi `bearer_token_env_var` / `http_headers` bila memakai PAT.

### 4.3 OpenAI Responses API (PAT)

```json
{
  "model": "gpt-5",
  "tools": [{
    "type": "mcp",
    "server_label": "cashflash",
    "server_url": "https://domain-anda.com/mcp",
    "headers": { "Authorization": "Bearer cfl_xxxx" },
    "require_approval": {
      "never": { "tool_names": ["list_accounts", "get_financial_summary"] }
    }
  }]
}
```

---

## 5. Gemini

### 5.1 Gemini Apps Developer Mode — custom MCP app

Gemini Apps kini bisa menguji custom MCP server lewat Developer Mode. Koneksi berjalan dari cloud Google, jadi endpoint wajib HTTPS publik.

1. Buka `https://gemini.google.com/devmode` (atau **Settings → Gemini Apps Developer Mode**).
2. Pada dialog **Choose an app**, klik **+ Create new**.
3. Isi **MCP Server URL** dengan `https://domain-anda.com/mcp`.
4. Jika memakai OAuth client manual, buka **Additional settings → Show more** dan isi Client ID/Secret. Untuk CashFlash, biarkan **Dynamic Client Registration** aktif.
5. Baca peringatan keamanan, centang persetujuan, lalu **Connect**.
6. Beri nama app (mis. `CashFlash`), periksa daftar **Available actions**, lalu **Connect**.
7. Uji dengan `@CashFlash tampilkan ringkasan keuangan saya`. Gunakan tab **Event Log** bila ada tool yang gagal, dan **Sync schema** setelah mengubah server.

### 5.2 Antigravity App / CLI / IDE (pengganti Gemini CLI)

Sejak 18 Juni 2026, Gemini CLI digantikan oleh **Antigravity CLI** untuk sebagian paket. Antigravity memakai `mcp_config.json` dengan struktur `mcpServers`.

Lokasi global (Windows):

```text
%USERPROFILE%\.gemini\config\mcp_config.json
```

Lokal stdio:

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": ["C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_..." }
    }
  }
}
```

Remote HTTP dengan PAT:

```json
{
  "mcpServers": {
    "cashflash": {
      "serverUrl": "https://domain-anda.com/mcp",
      "headers": { "Authorization": "Bearer cfl_..." }
    }
  }
}
```

Remote HTTP dengan OAuth: cukup `serverUrl`, lalu jalankan `/mcp` di CLI atau klik **Authenticate** di App/IDE. Antigravity mendukung CIMD dan DCR otomatis.

### 5.3 Gemini CLI (bila masih tersedia di akun Anda)

`~/.gemini/settings.json`:

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": ["C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_..." }
    }
  }
}
```

Periksa dengan `/mcp`.

---

## 6. Agent & editor lain

### Cursor

`%USERPROFILE%\.cursor\mcp.json` atau `.cursor/mcp.json` di proyek:

```json
{
  "mcpServers": {
    "cashflash": {
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": ["C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_..." }
    }
  }
}
```

Untuk remote, ganti dengan `"url": "https://domain-anda.com/mcp"` dan header bila memakai PAT.

### VS Code

Buat `.vscode/mcp.json`:

```json
{
  "servers": {
    "cashflash": {
      "type": "stdio",
      "command": "C:\\path\\ke\\php\\php.exe",
      "args": ["C:\\path\\ke\\cashflash-mcp\\bin\\mcp-stdio.php"],
      "env": { "MCP_TOKEN": "cfl_..." }
    }
  }
}
```

Untuk HTTP: `"type": "http"`, `"url": "https://domain-anda.com/mcp"`, dan `"headers"` bila perlu.

### Windsurf / Cline / Continue

Umumnya menerima format `mcpServers` yang sama dengan Cursor. Untuk klien yang hanya menerima URL, gunakan endpoint remote + OAuth, atau header `Authorization: Bearer <PAT>`.

### n8n / LangChain / HTTP client generik

Satu pesan JSON-RPC per `POST`. Header `Accept` wajib memuat dua tipe:

```bash
curl -X POST https://domain-anda.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'Authorization: Bearer cfl_xxx' \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"n8n","version":"1.0"}}}'
```

Simpan `Mcp-Session-Id` dari response, lalu sertakan pada request berikutnya:

```bash
curl -X POST https://domain-anda.com/mcp \
  -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' \
  -H 'Authorization: Bearer cfl_xxx' \
  -H 'Mcp-Session-Id: <session-id>' \
  -H 'MCP-Protocol-Version: 2025-11-25' \
  -d '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"list_accounts","arguments":{}}}'
```

Klien era `2026-07-28` cukup mengirim `params._meta["io.modelcontextprotocol/protocolVersion"] = "2026-07-28"` dan header `Mcp-Method`, tanpa session.

---

## 7. Tool yang tersedia

Total **24 tool**. Parameter lengkap dan contoh respons ada di [07 — Referensi Tool MCP](07-mcp-referensi-tool.md).

| Grup | Tool |
|---|---|
| Akun | `list_accounts`, `create_account`, `update_account`, `archive_account` |
| Transaksi | `list_transactions`, `get_transaction`, `create_transaction`, `update_transaction`, `delete_transaction` |
| Anggaran | `list_budgets`, `set_budget`, `copy_budget_previous_month` |
| Tabungan | `list_savings`, `create_saving`, `contribute_saving`, `withdraw_saving`, `purchase_saving` |
| Utang/piutang | `list_debts`, `create_debt`, `record_debt_payment` |
| Investasi | `list_investments`, `record_investment_trade` |
| Ringkasan | `get_financial_summary`, `list_categories` |

Semua nominal dalam IDR. Tambahkan `"dry_run": true` pada argumen untuk validasi bentuk tanpa menyimpan. Panggil `list_accounts` dan `list_categories` sebelum menulis. `purchase_saving` dipakai saat target tabungan sudah cukup dan ingin ditandai dibeli/dipakai.

---

## 8. Token & keamanan

```bash
# Buat PAT (nilai mentah hanya tampil sekali)
php bin/mcp-token.php create email@anda.com "Nama Klien" "finance:read finance:write" 90

# Daftar dan cabut
php bin/mcp-token.php list email@anda.com
php bin/mcp-token.php revoke cfl_ab12cd34
```

- Gunakan **satu token per klien** agar bisa dicabut terpisah.
- Token di config lokal tersimpan plaintext. Batasi izin file dan jangan commit ke Git.
- `.gitignore` dan `.dockerignore` sudah mengecualikan `storage/private/mcp/`.
- `finance:write` hanya diberikan ke akun berperan `user`; akun `monitor` read-only.
- Token lama `kfl_` tetap valid, tetapi token baru selalu `cfl_`.
- Untuk mencabut akses OAuth: hapus connector di aplikasi, atau hapus baris token di database lewat halaman MCP Token / `bin/mcp-token.php`.

---

## 9. Troubleshooting

| Gejala | Penyebab & solusi |
|---|---|
| `401 invalid_token` | Token salah/kedaluwarsa/dicabut, atau URL klien berbeda dari `MCP_BASE_URL`. Pastikan skema + host + port + path sama persis. |
| `401` hanya di connector cloud | Server tidak bisa diakses dari internet, memakai IP privat/VPN, port bukan 443, atau sertifikat TLS tidak valid. |
| `400 Mcp-Session-Id header required` | Panggil `initialize` lebih dulu, atau gunakan era stateless `2026-07-28`. |
| `406 Not Acceptable` | Header `Accept` harus memuat `application/json` **dan** `text/event-stream`. |
| `403 insufficient_scope` | Login ulang dan setujui `finance:write`; akun `monitor` memang read-only. |
| `Unknown tool: cashflash:set_budget` | Nama tool berprefix sudah dinormalisasi server. Panggil ulang `tools/list` di klien. |
| Claude Desktop tidak menampilkan CashFlash | JSON salah/berlokasi salah, Claude belum di-quit total, path `php.exe` salah, atau token ditolak. Cek config dan jalankan perintah verifikasi di 3.1. |
| Server MCP langsung mati | Jalankan perintah `php ... mcp-stdio.php` manual. Jika ada error, perbaiki dulu; Claude hanya menampilkan status gagal. |
| Connector ChatGPT tidak muncul | Cek paket/workspace dan izin **Create plugins with MCPs**. Custom MCP hanya di web, bukan mobile. |
| Gemini tidak menemukan tool | Pastikan Developer Mode aktif, URL HTTPS publik, dan klik **Sync schema** setelah perubahan server. |
| OAuth redirect mismatch | Pakai DCR/CIMD bila tersedia. Bila memakai client manual, daftarkan callback yang diminta aplikasi (Claude: `https://claude.ai/api/mcp/auth_callback`). |
| Token tiba-tiba invalid setelah ganti domain/tunnel | Audience token berubah. Perbarui `APP_URL`/`MCP_BASE_URL`/`MCP_ISSUER_URL`, restart, lalu autentikasi ulang. |
| `php -S` mati = koneksi mati | Untuk Claude Desktop gunakan `mcp-stdio.php` (tanpa server). Mode HTTP memang membutuhkan server yang berjalan. |

---

## 10. Template prompt

### 10.1 Untuk aplikasi chat (Claude.ai, ChatGPT Web, Gemini)

> Saya punya server MCP CashFlash di `https://domain-anda.com/mcp`. Bantu saya menghubungkannya lewat menu connector aplikasi ini. Server memakai OAuth 2.1 + PKCE dengan scope `finance:read` dan `finance:write`. Setelah terhubung, panggil `get_financial_summary` dan `list_accounts` untuk memastikan koneksi berhasil, lalu ringkas saldo saya. Jika aplikasi ini tidak mendukung custom MCP connector, jelaskan alternatifnya dan berikan langkah yang bisa saya jalankan sendiri.

### 10.2 Untuk agent yang punya akses terminal/file

> Hubungkan server MCP CashFlash ke lingkungan ini.
> - Proyek: `C:\path\ke\cashflash-mcp`
> - Endpoint remote: `https://domain-anda.com/mcp`
> - Untuk lokal, pakai `bin/mcp-stdio.php` dengan env `MCP_TOKEN`.
> - Buat/perbarui konfigurasi MCP klien ini dengan nama server `cashflash`.
> - Jangan menaruh token mentah di file yang akan di-commit.
> - Uji `initialize`, `tools/list`, dan `tools/call get_financial_summary`.
> - Jika gagal, baca error, perbaiki konfigurasi, lalu laporkan hasilnya.

---

## 11. Checklist akhir

1. `APP_URL`, `MCP_BASE_URL`, dan `MCP_ISSUER_URL` konsisten (HTTPS untuk connector cloud).
2. `php bin/migrate-mcp.php` sudah dijalankan pada database existing.
3. `POST /mcp` tanpa token → `401` + header `WWW-Authenticate`.
4. OAuth discovery aktif: `/.well-known/oauth-protected-resource` dan `/.well-known/oauth-authorization-server`. Untuk PHP built-in server, start dengan `public/router.php` agar URL discovery ini diarahkan ke metadata handler.
5. Token/PAT dibuat khusus per klien dan disimpan aman.
6. Claude Desktop diuji dengan `initialize` + `tools/list` (bagian 3.1).
7. Connector cloud diuji dengan `get_financial_summary`.
8. Setelah selesai, cabut token/connector yang tidak dipakai.
