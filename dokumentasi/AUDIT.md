# Audit CashFlash

Tanggal: 12 Desember 2026  
Cakupan: pembacaan statis entry point PHP, API/model finansial, UI JavaScript/CSS, konfigurasi runtime/deploy, serta endpoint MCP dan OAuth.

## Perbaikan yang diterapkan

- MCP modern `2026-07-28` sekarang mewajibkan metadata versi dan header routing `Mcp-Method`; `tools/call` juga mewajibkan `Mcp-Name`. Nilai header harus cocok dengan request JSON-RPC. `server/discover` kini menyertakan identitas server di `_meta`.
- Klien stdio menyintesis header transport modern dari metadata JSON-RPC sehingga tetap memakai dispatcher yang sama.
- CORS metadata OAuth, registrasi klien, token, dan revocation ditambahkan untuk konektor browser. Header `Mcp-Param-*` hanya diterima pada preflight MCP dari origin yang diizinkan.
- Endpoint MCP membaca maksimum satu byte di atas batas ukuran sebelum dispatcher memutuskan respons `413`; Dynamic Client Registration punya batas baca 64 KiB. Pemeriksaan JSON-RPC juga menolak envelope dengan `jsonrpc` atau `method` yang salah.
- Argumen tool kini diperiksa di server memakai skema yang diumumkan (field wajib/tambahan, tipe, rentang angka, panjang string, pola, dan enum). `dry_run` melaporkan batas validasinya dengan benar.
- Penerbitan access/refresh token dan pemakaian authorization/refresh token sekarang berada dalam transaksi yang sama, sehingga kegagalan penyimpanan token tidak meninggalkan kode terpakai atau refresh lama dicabut tanpa token baru.
- UI tidak lagi gagal saat akses `localStorage` ditolak oleh mode privat atau browser tertanam.
- Ditambahkan `.env.example` yang dirujuk README tetapi sebelumnya tidak tersedia.

## Batas dukungan yang perlu diketahui

- Transport yang disediakan adalah Streamable HTTP dan stdio. HTTP+SSE lama tidak tersedia. Dukungan protokol tidak dapat menjamin kompatibilitas setiap host: klien tetap perlu mendukung transport dan metode autentikasi yang dipakai.
- Produksi tetap memerlukan `APP_URL`, `MCP_BASE_URL`, dan `MCP_ISSUER_URL` dengan origin/path yang tepat; gunakan HTTPS untuk OAuth remote. Template `.env.example` hanya untuk pengembangan lokal.
- Pemeriksaan ini bersifat statis. Saya tidak menjalankan tes, PHP lint, deploy, atau uji visual/browser, jadi integrasi PostgreSQL, ekstensi PHP, reverse proxy, dan masing-masing klien MCP belum dibuktikan berjalan di host nyata.

---

## Pembaruan 15 Desember 2026

Audit statis diulang saat seluruh dokumentasi dipindahkan ke folder `dokumentasi/` dan disinkronkan dengan kode. Tidak ada perubahan pada logika aplikasi, route, service, model, database, atau konfigurasi runtime.

### Yang diverifikasi ulang

- `app/Mcp/ToolRegistry.php` mendefinisikan **24 tool**, termasuk `purchase_saving` yang sebelumnya belum tercatat di dokumen lama.
- Tiga migrasi tersedia dan idempoten: `001_mcp.sql`, `002_integrity.sql`, `003_savings_wallet_flow.sql`.
- `public/router.php` menangani URL bersih `/mcp`, `/mcp-tokens`, `/oauth/*`, dan `/.well-known/*` untuk PHP built-in server/PaaS.
- `.htaccess` root memblokir `.env`, folder internal, dan (setelah pembaruan ini) `dokumentasi/`.
- `tests/verify_static.php` dan `tests/test_mcp.php` tersedia dan lulus. `tests/test_mcp_quick.php` saat ini gagal dijalankan (lihat temuan di bawah).
- Konfigurasi token, OAuth, PKCE, audience binding, CORS, dan batas body 1 MiB sesuai penjelasan di `06-mcp-cara-kerja.md`.
- Aturan OTP reset password: 6 digit, hash SHA-256, 15 menit, 5 percobaan, rate limit per IP/email, password baru minimal 10 karakter.

### Temuan dan rekomendasi

| Tingkat | Temuan | Bukti | Rekomendasi |
|---|---|---|---|
| **Sedang** | Verifikasi sertifikat TLS dimatikan pada request ke Gemini. | `app/Services/GeminiService.php` baris 164 (`CURLOPT_SSL_VERIFYPEER => false`) dan baris 178 (`verify_peer`/`verify_peer_name` = false). | Ubah menjadi `true` dan uji ulang di lingkungan dengan CA valid. Risiko: *man-in-the-middle* dapat membaca API key dan isi prompt. |
| Rendah | Yahoo Finance bukan API resmi berbayar. | `YahooFinanceService` memakai endpoint chart/RSS/Search publik. | Pertahankan cache, fallback, dan monitoring; siapkan sumber alternatif bila Yahoo membatasi akses. |
| Rendah | CoinGecko public API memiliki rate limit. | `CryptoService` memakai `/simple/price` tanpa jaminan kuota. | Gunakan API key/demo key untuk produksi ramai; cache 60 detik sudah ada. |
| Rendah | Perlindungan folder hanya berlaku di Apache. | Proteksi memakai `.htaccess`; Nginx mengabaikannya. | Arahkan DocumentRoot ke `public/` atau tambahkan `deny` di konfigurasi Nginx. |
| Informasi | `public/router.php` ada di working tree tetapi belum tercatat di Git. | Status Git menunjukkan file untracked. | Pastikan file ikut di-commit sebelum deploy yang mengandalkan URL bersih di PHP built-in server/PaaS. |
| Informasi | Parameter `amount_idr` masih diterima schema investasi tetapi diabaikan. | `ToolRegistry` menandainya *ignored/deprecated*; `InvestmentModel::recordTrade()` menghitung ulang nominal kas. | Pertahankan sampai klien lama tidak memakainya, lalu hapus dari schema di versi berikutnya. |
| Informasi | Jalur AI hanya mendukung kripto BTC/ETH/SOL/BNB, sedangkan portofolio manual mendukung 20 koin. | Normalisasi di `GeminiService` vs `CryptoService::SUPPORTED_COINS`. | Catat sebagai batasan produk; perluas pemetaan bila fitur AI ingin setara portofolio manual. |
| Informasi | Pengiriman email berjalan sinkron di request PHP. | `MailerService::send()` memakai socket dengan timeout 12 detik. | Untuk volume besar, pindahkan ke antrean/layanan transaksional. |
| Rendah | `tests/test_mcp_quick.php` gagal dijalankan. | Baris 4 memuat `require __DIR__ . '/app/bootstrap-mcp.php'`; dari folder `tests/`, path itu menunjuk ke `tests/app/...` yang tidak ada. | Perbaiki menjadi `dirname(__DIR__) . '/app/bootstrap-mcp.php'` atau hapus file; sementara ini gunakan `php tests/test_mcp.php` yang lulus. |
| Informasi | Dokumen lama memuat data pribadi (path pengguna, email, token). | `panduan-konektor.md` versi lama. | Sudah diredaksi pada pembaruan ini; token yang pernah tertulis dianggap bocor dan perlu rotasi. |

### Batas audit ini

Pemeriksaan tetap bersifat statis. Tidak ada pengujian runtime, beban, atau uji connector nyata dalam pembaruan ini. Temuan TLS Gemini sengaja **tidak diperbaiki** karena lingkup pekerjaan hanya dokumentasi; perbaikan harus dilakukan di kode, diuji, lalu dicatat ulang di sini.
