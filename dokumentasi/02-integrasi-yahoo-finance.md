# 02 — Integrasi Yahoo Finance

Yahoo Finance dipakai untuk dua hal yang berbeda:

1. **Harga saham Indonesia (BEI/IDX)** — angka harga terakhir, harga penutupan sebelumnya, perubahan, dan persentase perubahan.
2. **Berita pasar** — artikel kripto dan saham Indonesia dari RSS Yahoo Finance, diperkaya dengan Search API.

Keduanya ditangani oleh satu service: `app/Services/YahooFinanceService.php`.

> **Penting:** Yahoo Finance bukan API resmi berbayar dengan kontrak layanan. Endpoint-nya bisa berubah, membatasi request, atau mengembalikan data kosong. Karena itu aplikasi memakai cache, fallback data lama, dan tidak menjadikan Yahoo sebagai satu-satunya sumber kebenaran.

---

## 1. Peta file

| File | Fungsi |
|---|---|
| `config/app.php` (bagian `yahoo_finance`) | Alamat endpoint, URL RSS, TTL cache, timeout. |
| `app/Services/YahooFinanceService.php` | Seluruh logika harga & berita. |
| `app/Controllers/InvestmentController.php` | Endpoint harga saham: `stocks`, `stockQuotes`, `stockQuote`. |
| `app/Controllers/NewsController.php` | Endpoint berita: `index`. |
| `public/api.php` | Memetakan action `market.stocks`, `market.stock.quotes`, `market.stock.quote`, `market.news`. |
| `public/assets/js/user.js` | `loadStockPrices()` dan pembaruan nilai portofolio saham. |
| `public/assets/js/news.js` | Render halaman Berita Pasar, filter, cache memori 5 menit. |
| `storage/private/cache/yahoo/` | File cache JSON (dibuat otomatis). |

### Konfigurasi terkait

| Variabel `.env` | Default | Arti |
|---|---|---|
| `YAHOO_SAHAM_BASE_URL` | `https://query1.finance.yahoo.com/v8/finance/chart` | Basis endpoint chart harga. |
| `YAHOO_SEARCH_URL` | `https://query1.finance.yahoo.com/v1/finance/search` | Endpoint pencarian berita. |
| `YAHOO_NEWS_RSS_URL` | `https://feeds.finance.yahoo.com/rss/2.0/headline` | Endpoint RSS berita. |
| `YAHOO_SAHAM_CACHE_SECONDS` | `300` | Umur cache harga (minimum 60 detik). |
| `YAHOO_NEWS_CACHE_SECONDS` | `300` | Umur cache berita (minimum 60 detik). |
| `YAHOO_SAHAM_TIMEOUT` | `10` | Timeout request (detik, minimum 3). |

---

## 2. Harga saham IDX

### 2.1 Endpoint yang dipanggil

```text
GET https://query1.finance.yahoo.com/v8/finance/chart/BBCA.JK?range=5d&interval=1d
```

- `BBCA` adalah kode saham BEI.
- `.JK` adalah akhiran yang dipakai Yahoo untuk Bursa Efek Indonesia.
- `range=5d&interval=1d` meminta data 5 hari terakhir dengan interval harian. Aplikasi hanya memakai bagian `meta`, bukan deret harga historis.

### 2.2 Normalisasi ticker

`YahooFinanceService::normalisasiTicker()`:

1. Mengubah input menjadi huruf besar dan memangkas spasi.
2. Menghapus akhiran `.JK` bila pengguna mengetik `BBCA.JK`.
3. Hanya menerima `A-Z` dan `0-9`, panjang 1–10 karakter.
4. Input aneh (spasi, tanda baca, ticker terlalu panjang) ditolak dengan `InvalidArgumentException`.

Contoh valid: `BBCA`, `bbri`, `TLKM.JK`. Contoh tidak valid: `BBCA;DROP`, `BANK BCA`, string kosong.

### 2.3 Alur `quote()`

```text
quote("BBCA")
   │
   ├─ normalisasi → "BBCA"
   ├─ symbol → "BBCA.JK"
   ├─ baca cache storage/private/cache/yahoo/bbca_jk.json
   │     └─ jika umur < 300 detik → kembalikan data + cached=true
   │
   ├─ request ke Yahoo
   ├─ ambil chart.result[0].meta
   ├─ price = regularMarketPrice ?? previousClose
   ├─ previous = previousClose ?? chartPreviousClose ?? price
   ├─ hitung change & change_percent
   ├─ simpan cache
   └─ kembalikan data + cached=false, stale=false
```

Jika request gagal tetapi cache lama ada:

```json
{
  "ticker": "BBCA",
  "price": 9875,
  "cached": true,
  "stale": true,
  "notice": "Menampilkan harga terakhir yang tersimpan."
}
```

Jika gagal dan tidak ada cache sama sekali, service melempar exception; endpoint mengembalikan error dan UI menandai ticker sebagai tidak tersedia.

### 2.4 Arti setiap field

| Field | Sumber / rumus | Arti |
|---|---|---|
| `ticker` | hasil normalisasi | Kode saham tanpa `.JK`. |
| `symbol` | `ticker + ".JK"` | Simbol Yahoo. |
| `name` | `longName` / `shortName` / ticker | Nama perusahaan. |
| `price` | `regularMarketPrice` atau `previousClose` | Harga terakhir yang tersedia. |
| `previous_close` | `previousClose` / `chartPreviousClose` / `price` | Harga penutupan hari sebelumnya. |
| `change` | `price - previous_close` | Perubahan nominal. |
| `change_percent` | `(price - previous) / previous * 100` | Perubahan persen. |
| `currency` | `meta.currency` (default `IDR`) | Mata uang. |
| `updated_at` | `regularMarketTime` | Waktu data pasar. |
| `source` | tetap `"Yahoo Finance"` | Sumber data. |

Contoh respons service:

```json
{
  "ticker": "BBCA",
  "symbol": "BBCA.JK",
  "name": "PT Bank Central Asia Tbk",
  "price": 9875,
  "previous_close": 9800,
  "change": 75,
  "change_percent": 0.7653,
  "currency": "IDR",
  "updated_at": "2026-12-15T16:00:00+07:00",
  "source": "Yahoo Finance",
  "cached": false,
  "stale": false
}
```

### 2.5 Endpoint aplikasi

| Action | Method | Input | Hasil |
|---|---|---|---|
| `market.stocks` | GET | — | Harga semua saham yang **dimiliki** pengguna. |
| `market.stock.quotes` | POST/GET | `tickers` (array atau string dipisah koma); default `BBCA, BBRI, TLKM, ASII, GOTO` | Banyak quote sekaligus. |
| `market.stock.quote` | POST | `ticker` | Satu quote. |

Ketiganya memanggil `requireAuth('user')`. Jika satu ticker gagal, ticker lain tetap diproses dan yang gagal masuk ke array `unavailable`.

Contoh respons `market.stock.quotes`:

```json
{
  "ok": true,
  "quotes": {
    "BBCA": { "ticker": "BBCA", "price": 9875, "change_percent": 0.76, "cached": false },
    "BBRI": { "ticker": "BBRI", "price": 4520, "change_percent": -0.44, "cached": true }
  },
  "unavailable": ["GOTO"],
  "fetched_at": "2026-12-15T16:05:00+07:00"
}
```

### 2.6 Di frontend

`public/assets/js/user.js`:

- `getStockWatchlist()` mengambil daftar saham yang dipantau/dimiliki dari state.
- `loadStockPrices(true/false)` memanggil `market.stock.quotes` dengan daftar ticker.
- Hasil disimpan di `state.stockQuotes` dan `state.stockPricesAt`.
- Harga serta persentase di kartu saham diperbarui tanpa memuat ulang halaman.
- Tombol refresh memaksa request baru, tetapi cache server tetap berlaku sampai TTL habis.

---

## 3. Berita pasar

### 3.1 Dua sumber yang digabung

| Sumber | Kelebihan | Kekurangan |
|---|---|---|
| **RSS** `feeds.finance.yahoo.com/rss/2.0/headline?s=...` | Memiliki judul, ringkasan, dan tanggal. | Tidak punya thumbnail; publisher harus ditebak dari domain. |
| **Search API** `query1.finance.yahoo.com/v1/finance/search` | Memiliki thumbnail, publisher, dan `relatedTickers`. | Ringkasan biasanya kosong. |

Keduanya digabung oleh `mergeNewsSources()` berdasarkan `id`:

- RSS memakai `guid`; bila kosong, `sha1(link)`.
- Search API memakai `uuid`; bila kosong, `sha1(link)`.
- Jika ID sama, data Search API memperkaya item RSS (thumbnail, publisher, `related_tickers`).
- Item Search API yang tidak ada di RSS tetap dimasukkan.

### 3.2 Simbol default

**Kripto:**

```text
BTC-USD, ETH-USD, SOL-USD, BNB-USD, LINK-USD, AVAX-USD
```

**Saham Indonesia:**

```text
BBCA.JK, BBRI.JK, TLKM.JK, ASII.JK, GOTO.JK, BMRI.JK, BBNI.JK, ^JKSE
```

`^JKSE` adalah indeks IHSG. Simbol milik pengguna ditambahkan di depan daftar agar berita portofolio lebih mungkin muncul.

### 3.3 Query Search API

| Kategori | Query |
|---|---|
| Kripto | `Bitcoin`, `Ethereum` (masing-masing 6 berita). |
| Saham | `Bank Rakyat Indonesia`, `Telkom Indonesia` (masing-masing 4 berita). |

Search API dipakai untuk *enrichment*, bukan sumber utama. Jika gagal, RSS tetap diproses.

### 3.4 Penyaringan relevansi

Setiap artikel diperiksa oleh `detectMatchedAssets()`:

1. `relatedTickers` dari Yahoo:
   - kategori kripto: simbol berakhiran `-USD` → tag `BTC`, `ETH`, dan seterusnya.
   - kategori saham: simbol berakhiran `.JK` atau `^JKSE` → tag `BBCA`, `IHSG`.
2. Kata kunci di judul + ringkasan (case-insensitive, batas kata).
3. Simbol yang benar-benar dimiliki pengguna.

Jika tidak ada satu pun yang cocok, artikel dibuang. Jika relevan tetapi tidak ada tag spesifik, dipakai tag umum `CRYPTO` atau `IDX`.

Sebagian kata kunci yang dipakai:

| Kripto | Tag | Saham | Tag |
|---|---|---|---|
| bitcoin, btc | BTC | bbca, bca, bank central asia | BBCA |
| ethereum, ether, eth | ETH | bbri, bri, bank rakyat indonesia | BBRI |
| solana, sol | SOL | bmri, bank mandiri | BMRI |
| binance, bnb | BNB | tlkm, telkom indonesia | TLKM |
| sui | SUI | asii, astra international | ASII |
| chainlink | LINK | goto, gojek, tokopedia | GOTO |
| avalanche, avax | AVAX | ihsg, jakarta | IHSG |
| crypto, blockchain, defi | (tanpa tag) | idx, indonesia, ojk | IDX |

### 3.5 Pengurutan dan penyeimbangan

1. **Dedupe** berdasarkan judul yang dinormalisasi (spasi dirapikan, huruf kecil).
2. **Urutkan**: artikel yang `in_portfolio=true` lebih dulu, lalu tanggal terbaru.
3. Mode `all`: `balanceNewsCategories()` mengambil sekitar setengah kripto dan setengah saham, lalu menyelang-seling agar tidak didominasi satu kategori.
4. `limit` dijepit ke rentang **4–30** (default 18).

### 3.6 Cache berita

- Nama file: `news_<kategori>_<md5(owned_crypto + owned_stocks)>.json`.
- TTL: `YAHOO_NEWS_CACHE_SECONDS` (default 300 detik).
- `force=1` melewati pembacaan cache, tetapi hasil baru tetap ditulis ke cache.
- Jika fetch gagal dan cache ada → data lama dikembalikan dengan `stale: true`.
- Jika fetch gagal dan tidak ada cache → exception → API membalas error umum 500 dan detail masuk log server.

### 3.7 Endpoint `market.news`

| Parameter | Nilai | Default | Catatan |
|---|---|---|---|
| `category` | `all`, `crypto`, `stock` | `all` | Nilai lain dianggap `all`. |
| `limit` | 4–30 | 18 | Di luar rentang dijepit. |
| `portfolio` | `1` | `0` | Hanya tampilkan berita yang menyangkut aset pengguna. |
| `force` | `1` | `0` | Paksa ambil data baru. |

Controller juga mengirim `owned_crypto` dan `owned_stocks` agar UI bisa menandai berita portofolio.

Contoh respons:

```json
{
  "ok": true,
  "news": [
    {
      "id": "abc123",
      "title": "Bitcoin naik setelah data inflasi...",
      "summary": "Ringkasan singkat...",
      "url": "https://finance.yahoo.com/news/...",
      "publisher": "Yahoo Finance",
      "published_at": "2026-12-15T09:30:00+07:00",
      "thumbnail": "https://...",
      "category": "crypto",
      "matched_assets": ["BTC"],
      "in_portfolio": true
    }
  ],
  "owned_crypto": ["BTC", "ETH"],
  "owned_stocks": ["BBCA"],
  "source": "Yahoo Finance",
  "fetched_at": "2026-12-15T10:00:00+07:00",
  "cached": false,
  "stale": false
}
```

### 3.8 Di frontend (`news.js`)

- Cache memori 5 menit per kombinasi kategori + filter portofolio.
- Tombol refresh dibatasi (throttle) 30 detik agar tidak membanjiri server.
- Filter kategori: Semua / Kripto / Saham.
- Filter "Hanya aset saya" memanggil `portfolio=1`.
- Kartu berita menampilkan badge kategori, tag aset, penanda portofolio, publisher, waktu relatif, dan link keluar.
- Jika `stale=true`, UI memberi tahu bahwa data mungkin tertunda.

---

## 4. Keamanan dan kualitas data

- URL artikel disaring: hanya `http`/`https` dan harus lolos `FILTER_VALIDATE_URL`.
- Teks di-*escape* di frontend sebelum dirender (`esc()`), sehingga judul berita tidak bisa menyuntikkan HTML.
- RSS diparse dengan `LIBXML_NONET` agar tidak mengambil resource jaringan tambahan saat parsing.
- `libxml_use_internal_errors(true)` mencegah warning XML membanjiri output.
- Request keluar memakai cURL dengan verifikasi TLS aktif; bila cURL tidak ada, fallback `file_get_contents` juga memverifikasi peer.
- Tidak ada API key Yahoo yang disimpan.

---

## 5. Cara menambah saham atau kata kunci

### Menambah saham ke daftar berita default

Edit `fetchIndonesianStockNews()` di `app/Services/YahooFinanceService.php`, tambahkan simbol ke array `$idxSymbols` (format `.JK`). Untuk indeks, gunakan simbol Yahoo seperti `^JKSE`.

### Menambah kata kunci

Tambahkan pasangan `'kata kunci' => 'TAG'` ke `IDX_KEYWORDS` atau `CRYPTO_KEYWORDS`. Gunakan huruf kecil; pencocokan dilakukan case-insensitive dengan batas kata.

### Mengubah jumlah berita

Ubah nilai `limit` di request atau default di `news()`. Ingat batas 4–30.

---

## 6. Pengujian

### Uji langsung ke Yahoo (PowerShell)

```powershell
$u = 'https://query1.finance.yahoo.com/v8/finance/chart/BBCA.JK?range=5d&interval=1d'
$r = Invoke-RestMethod -Uri $u -Headers @{ 'User-Agent' = 'CashFlash/1.0' }
$r.chart.result[0].meta | Select-Object symbol, regularMarketPrice, previousClose, currency, regularMarketTime
```

### Uji RSS

```powershell
$u = 'https://feeds.finance.yahoo.com/rss/2.0/headline?s=BBCA.JK,BBRI.JK&region=US&lang=en-US'
(Invoke-WebRequest -Uri $u -Headers @{ 'User-Agent' = 'CashFlash/1.0' }).Content.Substring(0, 500)
```

### Uji endpoint aplikasi

Buka dashboard, login sebagai `user`, lalu:

1. Buka halaman **Saham ID** dan tekan refresh harga.
2. Buka **Tools → Berita**, ganti filter, dan tekan refresh.
3. Di DevTools → Network, cek request `api.php?action=market.stock.quotes` dan `api.php?action=market.news`.

Endpoint ini membutuhkan session + CSRF, jadi tidak bisa dites hanya dengan `curl` tanpa cookie login.

### Membersihkan cache

Hapus isi `storage/private/cache/yahoo/`. Folder akan dibuat ulang otomatis. Jangan hapus seluruh `storage/private/` karena berisi bukti laporan.

---

## 7. Troubleshooting

| Gejala | Kemungkinan penyebab | Solusi |
|---|---|---|
| Semua harga kosong | Yahoo membalas non-200 / rate limit | Tunggu, cek log, coba lagi; cache lama akan dipakai bila ada. |
| Satu ticker kosong | Kode saham salah atau tidak terdaftar di Yahoo | Pastikan kode BEI benar, mis. `BBCA`, bukan `BCA`. |
| Harga tidak berubah | Cache 300 detik masih berlaku | Tunggu TTL atau hapus file cache. |
| `notice` "harga terakhir tersimpan" | Request gagal, fallback ke cache | Normal saat gangguan sementara; pantau log. |
| Berita kosong | RSS/Search API gagal atau tidak ada artikel cocok | Cek koneksi keluar server, coba `force=1`, lihat log. |
| Berita didominasi satu kategori | Distribusi sumber tidak seimbang | Mode `all` sudah menyeimbangkan; tambah aset portofolio agar berita relevan lebih banyak. |
| Berita Indonesia sedikit | Feed Yahoo berbahasa Inggris dan berfokus global | Tambahkan kata kunci/simbol, atau integrasikan sumber berita lokal sebagai service baru. |
| Timeout | Jaringan server lambat / Yahoo lambat | Naikkan `YAHOO_SAHAM_TIMEOUT` secara wajar; jangan terlalu tinggi agar request tidak menggantung. |
| Thumbnail tidak muncul | Search API tidak menyediakan resolusi | Normal; UI menampilkan placeholder. |

---

## 8. Batasan yang perlu diketahui

- Data harga bisa tertunda dan tidak cocok untuk eksekusi trading real-time.
- `previous_close` bisa berasal dari `chartPreviousClose` bila `previousClose` tidak tersedia; artinya pembandingnya bukan selalu penutupan hari kalender sebelumnya.
- Berita adalah agregasi pihak ketiga; aplikasi tidak memverifikasi kebenaran isi artikel.
- Kategori dan tag bergantung pada kata kunci. Artikel yang tidak menyebut kata kunci atau simbol yang dikenal bisa terlewat.
- Yahoo dapat mengubah struktur JSON tanpa pemberitahuan. Jika itu terjadi, `quote()` akan melempar error dan endpoint melaporkan ticker tidak tersedia.

---

Lanjutkan ke [03 — Integrasi CoinGecko](03-integrasi-coingecko.md).
