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
