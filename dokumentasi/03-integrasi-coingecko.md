# 03 — Integrasi CoinGecko

CoinGecko menyediakan **harga pasar kripto**. CashFlash memakainya untuk:

1. Menampilkan harga 20 koin dalam USD dan IDR.
2. Menghitung nilai pasar portofolio dan *Unrealized PnL* di browser.
3. Memberi nilai Rupiah saat pengguna mengimpor wallet watch-only.

File utama: `app/Services/CryptoService.php`.

> **Penting:** CoinGecko public API memiliki batas request. Aplikasi menyimpan cache 60 detik dan memakai data cache terakhir bila API gagal. Untuk produksi dengan trafik tinggi, gunakan API key (demo/pro) agar tidak cepat terkena limit.

---

## 1. Peta file

| File | Fungsi |
|---|---|
| `config/app.php` (bagian `coingecko`, `fx`) | API key, base URL, kurs USD→IDR. |
| `app/Services/CryptoService.php` | Daftar koin, harga, saldo on-chain. |
| `app/Models/InvestmentModel.php` | Simpan wallet, aset, trade, hitung kas. |
| `app/Controllers/InvestmentController.php` | Endpoint harga & aksi portofolio. |
| `public/api.php` | Action `crypto.prices`, `crypto.wallet.save`, `crypto.holding.save`, `crypto.trade`, `investments.trade`. |
| `public/assets/js/user.js` | Render harga, PnL, chart, dan form trade. |
| `storage/private/cache/crypto/prices.json` | Cache harga. |

### Konfigurasi

| Variabel | Default | Arti |
|---|---|---|
| `COINGECKO_API_KEY` | kosong | Opsional. Dikirim sebagai header `x-cg-demo-api-key`. |
| `COINGECKO_BASE_URL` | `https://api.coingecko.com/api/v3` | Basis API. |
| `USD_IDR_RATE` | `16000` | Kurs yang dipakai **server** untuk menghitung nominal kas saat trade kripto. |

---

## 2. Daftar 20 koin yang didukung

Didefinisikan di `CryptoService::SUPPORTED_COINS`. Setiap koin punya `id` CoinGecko, `symbol`, `name`, `pair` TradingView, `narrative`, dan `chain` (jika bisa dicek on-chain).

| Symbol | CoinGecko ID | Chain on-chain |
|---|---|---|
| BTC | `bitcoin` | Bitcoin |
| ETH | `ethereum` | Ethereum |
| SOL | `solana` | Solana |
| BNB | `binancecoin` | — |
| SUI | `sui` | Sui |
| LINK | `chainlink` | — |
| AVAX | `avalanche-2` | — |
| NEAR | `near` | — |
| QNT | `quant-network` | — |
| OP | `optimism` | — |
| AAVE | `aave` | — |
| ONDO | `ondo-finance` | — |
| HYPE | `hyperliquid` | — |
| UNI | `uniswap` | — |
| MORPHO | `morpho` | — |
| TAO | `bittensor` | — |
| RENDER | `render-token` | — |
| AKT | `akash-network` | — |
| FIL | `filecoin` | — |
| ZEC | `zcash` | — |

Koin di luar daftar ini ditolak saat menyimpan trade kripto ("Aset kripto tidak didukung"). Daftar sengaja dibatasi agar UI, ikon, dan pasangan TradingView konsisten.

---

## 3. Harga pasar

### 3.1 Endpoint

```text
GET https://api.coingecko.com/api/v3/simple/price
    ?ids=bitcoin,ethereum,solana,...
    &vs_currencies=usd,idr
    &include_24hr_change=true
    &include_last_updated_at=true
```

- `ids` diambil dari seluruh `SUPPORTED_COINS` (20 ID).
- `vs_currencies=usd,idr` meminta dua mata uang sekaligus.
- `include_24hr_change=true` untuk badge persentase 24 jam.
- `include_last_updated_at=true` untuk waktu pembaruan.

Header:

```text
Accept: application/json
User-Agent: CashFlash/1.0
x-cg-demo-api-key: <opsional>
```

### 3.2 Alur `getPrices()`

```text
getPrices()
   │
   ├─ pastikan folder storage/private/cache/crypto ada
   ├─ baca prices.json
   │     └─ jika {time, data} dan umur < 60 detik → return data
   │
   ├─ susun URL + ids
   ├─ file_get_contents (timeout 10 detik, ignore_errors)
   ├─ json_decode
   │     ├─ sukses & tidak kosong → tulis cache → return data
   │     └─ gagal → baca cache lama (tanpa batas umur) → return
   └─ tidak ada cache → return []
```

Controller `cryptoPrices()`:

- `requireAuth()` (semua role yang login).
- Jika hasil kosong → `502 {"ok":false,"message":"Harga pasar sedang tidak tersedia..."}`.
- Jika ada → `{"ok":true,"prices":{...},"source":"CoinGecko","fetched_at":"..."}`.

Contoh bentuk data:

```json
{
  "bitcoin": {
    "usd": 104500,
    "idr": 1672000000,
    "usd_24h_change": 1.82,
    "last_updated_at": 1765789200
  },
  "ethereum": {
    "usd": 3900,
    "idr": 62400000,
    "usd_24h_change": -0.45,
    "last_updated_at": 1765789200
  }
}
```

### 3.3 Cache

- File: `storage/private/cache/crypto/prices.json`.
- Struktur: `{"time": <unix>, "data": { ... }}`.
- TTL: **60 detik**.
- Fallback: bila API gagal, cache lama dipakai tanpa memedulikan umur. Ini membuat halaman tetap bisa menampilkan harga terakhir.
- Folder dibuat otomatis dengan izin `0770`.

### 3.4 Di frontend

`loadCryptoPrices(force)` di `public/assets/js/user.js`:

1. Hanya berjalan di halaman `crypto`, kecuali dipaksa.
2. Memanggil `crypto.prices`.
3. Menyimpan hasil ke `state.prices` dan waktu ke `state.pricesAt`.
4. Memperbarui ticker harga & persentase 24 jam.
5. Memanggil `updatePortfolioValues()` dan `drawCryptoPnlChart()`.
6. Bila gagal, menampilkan "Gagal memuat kurs terkini" tanpa merusak halaman.

---

## 4. Portofolio dan PnL

### 4.1 Apa yang disimpan server

Saat trade kripto dicatat (`InvestmentModel::recordTrade()`):

| Data | Disimpan di |
|---|---|
| Simbol, nama, pasangan TradingView | `aset_investasi` |
| Jumlah unit | `aset_investasi.jumlah_unit` |
| Harga beli rata-rata (USD) | `aset_investasi.harga_beli_rata` |
| Riwayat trade | `transaksi_investasi` |
| Pergerakan kas | `transaksi` + `akun.saldo` |

Aturan penting:

- **Harga rata-rata** dihitung ulang saat beli; saat jual, jumlah unit berkurang dan PnL realisasi dicatat.
- **Nominal kas dihitung server**, bukan dari `amount_idr` kiriman klien. Ini mencegah orang "membeli" aset dengan kas Rp1.000.
- Rumus kas kripto:

```text
cashAmount = (quantity × price_usd + fee_usd) × USD_IDR_RATE   // untuk beli
cashAmount = (quantity × price_usd - fee_usd) × USD_IDR_RATE   // untuk jual
```

- Untuk saham, `qty = lots × 100` dan harga dalam IDR.

### 4.2 Apa yang dihitung browser

`updatePortfolioValues()`:

```text
market value = harga USD sekarang × quantity
cost basis   = average_buy_price_usd × quantity
PnL          = market value - cost basis
PnL %        = PnL / cost basis × 100
```

Total portofolio dijumlahkan dalam USD. Untuk konversi ke Rupiah, browser memakai rasio dari harga BTC:

```text
usdToIdrRate = harga BTC dalam IDR / harga BTC dalam USD
```

Jika salah satu harga BTC tidak tersedia, dipakai fallback `16000`.

> **Catatan:** server memakai `USD_IDR_RATE` dari `.env`, sedangkan tampilan browser memakai rasio BTC dari CoinGecko. Keduanya bisa berbeda sedikit. Ini bukan bug pembukuan: nominal kas yang benar-benar tersimpan selalu dihitung server; rasio browser hanya untuk tampilan estimasi.

### 4.3 Chart

`drawCryptoPnlChart()` membuat bar chart Chart.js dengan dua dataset per aset: modal entry (USD) dan nilai pasar (USD). Chart dirender ulang setiap harga baru masuk.

---

## 5. Wallet watch-only dan saldo on-chain

### 5.1 Prinsip

CashFlash **tidak pernah** meminta private key, seed phrase, atau file wallet. Yang disimpan hanya:

- jaringan (`Bitcoin`, `Ethereum`, `Solana`, `Sui`, atau aliasnya),
- alamat publik,
- label.

Jika input terlihat seperti private key (hex 64+ karakter, opsional `0x`), server menolak dengan pesan tegas.

### 5.2 Alur impor

```text
Pengguna mengisi chain + address + label
        │
        ▼
InvestmentModel::saveWatchOnlyWallet()
        ├─ validasi panjang & pola private key
        ├─ INSERT ... ON CONFLICT (user, chain, address)
        ├─ audit crypto.wallet_added
        └─ jika chain dikenali:
              ├─ CryptoService::getWalletBalance()
              ├─ jika saldo > 0:
              │    ├─ hitung nilai IDR (harga CoinGecko)
              │    ├─ buat/ubah aset investasi
              │    ├─ buat akun kas "Dompet <SYMBOL> (...)"
              │    └─ catat transaksi opening/penyesuaian
              └─ pesan hasil
```

Efek samping yang perlu dipahami: impor wallet **membuat akun kas baru** bernama `Dompet BTC (label)` dan mencatat saldo awal sebesar nilai Rupiah saat impor. Jika wallet diimpor ulang dan saldo berubah, sistem membuat transaksi penyesuaian (`income`/`expense`) sebesar selisihnya.

### 5.3 Endpoint on-chain

| Chain | Endpoint | Konversi |
|---|---|---|
| Bitcoin | `https://blockchain.info/q/addressbalance/<address>` | satoshi ÷ 1e8 |
| Ethereum | `https://ethereum-rpc.publicnode.com` (`eth_getBalance`) | wei ÷ 1e18, memakai `bcmath` |
| Solana | `https://api.mainnet-beta.solana.com` (`getBalance`) | lamport ÷ 1e9 |
| Sui | `https://graphql.mainnet.sui.io/graphql` | totalBalance ÷ 1e9, memakai `bcmath` |

Catatan:

- Semua request memakai cURL, timeout 8 detik, dan verifikasi TLS aktif.
- Jika cURL tidak tersedia, fungsi ini tidak berjalan (return `null`), tetapi halaman tetap bisa dipakai.
- Saldo token ERC-20/SPL selain koin native tidak dihitung. Yang dibaca hanya saldo native (BTC/ETH/SOL/SUI).
- Alamat yang salah format biasanya menghasilkan saldo `null`, bukan error fatal.

---

## 6. Endpoint portofolio

| Action | Method | Input utama | Efek |
|---|---|---|---|
| `crypto.prices` | GET | — | Harga 20 koin. |
| `investments.trade` | POST | `asset_type`, `side`, `account_id`, `symbol`, `quantity`/`lots`, `price`, `fee`, `trade_date`, `wallet_id`, `name` | Catat trade saham/kripto + ubah kas. |
| `crypto.trade` | POST | Sama, `asset_type` dipaksa `crypto` | Catat trade kripto. |
| `crypto.holding.save` | POST | Sama, `asset_type` dipaksa `crypto` | Simpan/perbarui kepemilikan. |
| `crypto.wallet.save` | POST | `chain`, `address`, `label` | Simpan wallet watch-only + impor saldo. |

Semua membutuhkan login `user` (kecuali `crypto.prices` yang cukup login).

Contoh `crypto.trade`:

```json
{
  "side": "buy",
  "account_id": 3,
  "symbol": "BTC",
  "quantity": 0.001,
  "price": 104500,
  "fee": 1.5,
  "trade_date": "2026-12-15"
}
```

Hasil:

```json
{
  "ok": true,
  "message": "Transaksi kripto dicatat.",
  "trade_id": 42
}
```

---

## 7. Pengujian

### Uji CoinGecko langsung

```powershell
$u = 'https://api.coingecko.com/api/v3/simple/price?ids=bitcoin,ethereum&vs_currencies=usd,idr&include_24hr_change=true'
Invoke-RestMethod -Uri $u -Headers @{ 'User-Agent' = 'CashFlash/1.0' } | ConvertTo-Json -Depth 5
```

### Uji cache

1. Buka halaman Kripto.
2. Hapus `storage/private/cache/crypto/prices.json`.
3. Refresh halaman; file harus dibuat kembali.
4. Dalam 60 detik, request berikutnya tidak memanggil CoinGecko (bisa dicek dari log jaringan/API key usage).

### Uji wallet

Gunakan alamat publik yang dikenal, misalnya alamat Bitcoin yang memang memiliki saldo. Jangan pernah memakai private key. Setelah impor, cek:

- baris baru di `dompet_kripto`,
- baris di `aset_investasi`,
- akun kas baru dan transaksi opening.

---

## 8. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| Semua harga kosong + HTTP 502 | CoinGecko limit/outage dan cache kosong | Tunggu, cek koneksi keluar, pertimbangkan API key. |
| Harga tidak berubah | Cache 60 detik | Tunggu atau hapus file cache. |
| Harga tampil tetapi PnL aneh | `average_buy_price` atau `quantity` salah | Periksa riwayat trade; edit lewat pencatatan ulang sesuai kebijakan aplikasi. |
| Nilai Rupiah berbeda dari kas | Browser memakai rasio BTC, server memakai `USD_IDR_RATE` | Sesuaikan `USD_IDR_RATE` atau pahami bahwa selisih hanya pada tampilan estimasi. |
| Trade ditolak "Aset kripto tidak didukung" | Simbol tidak ada di 20 koin | Gunakan simbol yang didukung. |
| Saldo wallet `null` | Chain tidak dikenal, alamat salah, RPC down, atau cURL tidak ada | Cek chain/address, coba lagi, pastikan ekstensi cURL aktif. |
| Impor wallet membuat akun baru | Perilaku desain | Akun tersebut menampung nilai Rupiah aset watch-only. |
| `bcmath` tidak ada | Konversi ETH/SUI gagal | Aktifkan ekstensi `bcmath` di PHP. |

---

## 9. Keamanan

- Hanya alamat publik yang disimpan; private key ditolak dengan pola deteksi.
- Tidak ada seed phrase di database, log, atau frontend.
- API key CoinGecko hanya dikirim dari server, tidak pernah ke browser.
- Endpoint harga membutuhkan login, sehingga tidak menjadi proxy publik terbuka.
- Semua nominal kas dihitung ulang di server; input `amount_idr` dari klien diabaikan untuk trade.

---

Lanjutkan ke [04 — Integrasi Gemini](04-integrasi-gemini.md).
