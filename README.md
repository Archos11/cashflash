# CashFlash

Aplikasi keuangan pribadi multiuser berbasis PHP 8.2+ dan PostgreSQL, dengan server MCP untuk menghubungkan aplikasi AI ke data keuangan.

## Dokumentasi

Seluruh dokumentasi proyek ada di folder [`dokumentasi/`](dokumentasi/README.md):

| Dokumen | Isi |
|---|---|
| [README](dokumentasi/README.md) | Ringkasan aplikasi, peta dokumen, quick start, glosarium. |
| [01 — Arsitektur & Routing](dokumentasi/01-arsitektur-dan-routing.md) | Alur request, controller, model, service, frontend. |
| [02 — Yahoo Finance](dokumentasi/02-integrasi-yahoo-finance.md) | Harga saham IDX dan berita pasar. |
| [03 — CoinGecko](dokumentasi/03-integrasi-coingecko.md) | Harga kripto, portofolio, wallet watch-only. |
| [04 — Gemini](dokumentasi/04-integrasi-gemini.md) | Asisten AI teks dan voice note. |
| [05 — SMTP](dokumentasi/05-integrasi-smtp-email.md) | Email OTP reset password. |
| [06 — Cara Kerja MCP](dokumentasi/06-mcp-cara-kerja.md) | Protokol, OAuth, token, routing, database MCP. |
| [07 — Referensi Tool MCP](dokumentasi/07-mcp-referensi-tool.md) | 24 tool, parameter, dan contoh. |
| [08 — Deployment & Operasional](dokumentasi/08-deployment-dan-operasional.md) | Deploy, migrasi, backup, troubleshooting. |
| [Panduan Konektor](dokumentasi/panduan-konektor.md) | Menghubungkan Claude, ChatGPT, Gemini, Cursor. |
| [AUDIT](dokumentasi/AUDIT.md) | Catatan audit keamanan dan rekomendasi. |

## Mulai cepat

```bash
cp .env.example .env
psql -U postgres -d cashflash -f database/schema.sql
php bin/create-admin.php "Administrator" admin@example.com "PasswordMinimal12"
php -S 127.0.0.1:8000 -t public public/router.php
```

Buka `http://127.0.0.1:8000`. Detail lengkap ada di [dokumentasi/README.md](dokumentasi/README.md).

Jangan meng-commit `.env`, token, atau kunci API. Folder `dokumentasi/` diblokir dari akses web lewat `.htaccess` root.
