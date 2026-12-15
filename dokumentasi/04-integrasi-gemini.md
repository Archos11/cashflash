# 04 — Integrasi Gemini (Asisten AI)

Fitur **Input dengan AI** mengubah kalimat bebas atau rekaman suara menjadi data keuangan terstruktur. Contoh:

> "Tadi beli makan siang 25 ribu pakai kas."

Gemini tidak langsung menyimpan transaksi. Ia membuat **draft** yang harus diperiksa dan dikonfirmasi pengguna. Pendekatan ini sengaja dipilih agar AI tidak pernah menjadi satu-satunya pihak yang menulis data keuangan.

File utama: `app/Services/GeminiService.php`.

---

## 1. Enam domain yang dikenali

| Intent | Contoh ucapan | Data yang diekstrak |
|---|---|---|
| `transaksi` | "Bayar listrik 350 ribu dari BCA" | tipe, nominal, kategori, akun, tanggal, deskripsi |
| `akun` | "Buat rekening baru BCA dengan saldo 1 juta" | nama, jenis, saldo awal, nomor akun |
| `anggaran` | "Anggaran makan bulan ini 2 juta" | kategori, limit, bulan |
| `tabungan` | "Menabung untuk laptop 15 juta sampai Juni" | nama target, nominal, tanggal target, catatan |
| `hutang_piutang` | "Saya pinjam 500 ribu dari Budi" | jenis (payable/receivable), nama orang, nominal, jatuh tempo |
| `investasi` | "Beli 1 lot BBCA di harga 9.800" | jenis aset, simbol, aksi, jumlah, harga, akun |

---

## 2. Peta file

| File | Fungsi |
|---|---|
| `config/app.php` (bagian `gemini`) | API key dan model utama. |
| `app/Services/GeminiService.php` | Prompt, JSON Schema, request HTTP, fallback model, normalisasi hasil. |
| `app/Controllers/AiController.php` | Endpoint `parse`, `confirm`, `cancel`. |
| `app/Models/AiDraftModel.php` | Simpan & ubah status draft di tabel `draft_ai`. |
| `public/api.php` | Action `ai.parse`, `ai.confirm`, `ai.cancel`. |
| `public/assets/js/app-asisten.js` | UI input teks/voice, review draft, konfirmasi. |
| `public/assets/js/user.js` | Tombol pintas AI di halaman keuangan. |
| `database/schema.sql` | Definisi tabel `draft_ai`. |

### Konfigurasi

| Variabel | Default | Arti |
|---|---|---|
| `GEMINI_API_KEY` | kosong | Kunci API Google AI Studio. Wajib untuk fitur AI. |
| `GEMINI_MODEL` | `gemini-3.1-flash-lite` | Model utama. |

Jika key kosong atau masih `YOUR_GEMINI_API_KEY`, service langsung melempar error yang jelas.

---

## 3. Alur lengkap

```text
Pengguna mengetik teks / merekam suara
        │
        ▼
POST api.php?action=ai.parse  (multipart jika audio)
        │
        ├─ requireAuth('user')
        ├─ validasi source_type: text | voice
        ├─ validasi panjang teks ≤ 4.000 karakter
        ├─ validasi audio ≤ 20 MB + MIME whitelist
        ├─ ambil nama akun aktif milik pengguna
        ├─ tutup session agar request Gemini tidak menahan lock
        ▼
GeminiService::extract()
        ├─ susun prompt + konteks + tanggal hari ini
        ├─ kirim ke Gemini (JSON schema, temperature 0.1)
        ├─ fallback model bila model utama sibuk/tidak tersedia
        ├─ decode JSON hasil
        ├─ normalisasi intent, tipe, kategori, tanggal, nominal
        └─ tandai missing_fields / is_ambiguous
        ▼
AiDraftModel::create() → draft_ai status "pending"
        ▼
Response: draft_id, intent, payload, message
        ▼
UI menampilkan form review yang bisa diedit
        ▼
POST ai.confirm { draft_id, ...field yang diedit }
        ├─ lock draft FOR UPDATE, status → "processing"
        ├─ gabungkan payload draft + koreksi pengguna
        ├─ panggil model yang sesuai (transaksi/akun/...)
        ├─ sukses → status "confirmed" + id_entitas
        └─ gagal → rollback + status kembali "pending"
```

### Mengapa memakai draft?

- AI bisa salah menangkap nominal, kategori, atau akun.
- Pengguna tetap melihat dan menyetujui sebelum saldo berubah.
- Draft bisa dibatalkan tanpa efek samping.
- Jika penyimpanan gagal, draft kembali `pending` dan bisa dicoba lagi.

### Status draft

| Status | Arti |
|---|---|
| `pending` | Menunggu review/konfirmasi. |
| `processing` | Sedang diproses; dikunci agar tidak dikonfirmasi dua kali. |
| `confirmed` | Sudah disimpan; menyimpan `id_entitas` hasil. |
| `cancelled` | Dibatalkan pengguna. |

`AiDraftModel::resetStuckProcessing()` tersedia untuk mengembalikan draft `processing` yang macet lebih dari 10 menit menjadi `pending`.

---

## 4. Isi request ke Gemini

### 4.1 Prompt

Prompt menjelaskan:

- Peran: parser keuangan pribadi berbahasa Indonesia.
- Enam domain dan artinya.
- Konteks yang dipilih pengguna (`auto`, `transaksi`, dan seterusnya).
- Daftar nama akun milik pengguna (agar AI bisa memilih akun yang benar).
- Tanggal hari ini (agar "kemarin" atau "bulan ini" bisa ditafsirkan).
- Aturan ambiguitas:
  - Jika konteks pilihan tidak cocok dengan ucapan → `is_ambiguous=true`, isi `candidate_intents` dan `ambiguity_reason`.
  - Jika ucapan memang bermakna ganda → jangan menebak diam-diam.
  - Jangan mengarang nominal/nama akun; gunakan `null` dan masukkan ke `missing_fields`.
  - `confidence` 0.0–1.0.

### 4.2 Audio

Jika `source_type=voice`:

- File dibaca dari upload sementara.
- Maksimal **20 MB**.
- Dikirim sebagai `inlineData` dengan `mimeType` dan `data` base64.
- MIME yang dipetakan: `audio/webm`, `audio/ogg`, `audio/wav`, `audio/mp3`, `audio/mp4`/`m4a`, `audio/aac`, `audio/flac`.
- Jika MIME tidak dikenal tetapi diawali `audio/`, nilai itu dipakai; jika tetap tidak dikenal, fallback `audio/webm`.
- Tidak ada penyimpanan permanen file audio.

### 4.3 Generation config

```json
{
  "contents": [{ "role": "user", "parts": [ ... ] }],
  "generationConfig": {
    "responseMimeType": "application/json",
    "responseSchema": { ... },
    "temperature": 0.1
  },
  "safetySettings": [
    { "category": "HARM_CATEGORY_HARASSMENT", "threshold": "BLOCK_ONLY_HIGH" },
    { "category": "HARM_CATEGORY_HATE_SPEECH", "threshold": "BLOCK_ONLY_HIGH" },
    { "category": "HARM_CATEGORY_SEXUALLY_EXPLICIT", "threshold": "BLOCK_ONLY_HIGH" },
    { "category": "HARM_CATEGORY_DANGEROUS_CONTENT", "threshold": "BLOCK_ONLY_HIGH" }
  ]
}
```

`responseSchema` memaksa Gemini mengembalikan JSON dengan field yang sudah ditentukan, bukan teks bebas. Temperature rendah membuat hasil lebih konsisten.

### 4.4 Field schema

Field wajib di root:

```text
intent, confidence, is_ambiguous, candidate_intents, missing_fields, questions
```

Field data dikelompokkan per domain:

| Domain | Field |
|---|---|
| Transaksi | `transaksi_type`, `transaksi_amount`, `transaksi_category`, `transaksi_description`, `transaksi_date`, `transaksi_account_name`, `transaksi_destination_account_name` |
| Akun | `akun_name`, `akun_type`, `akun_balance`, `akun_number` |
| Anggaran | `anggaran_category`, `anggaran_limit_amount`, `anggaran_month` |
| Tabungan | `tabungan_name`, `tabungan_target_amount`, `tabungan_target_date`, `tabungan_notes` |
| Utang/piutang | `hutang_type`, `hutang_person_name`, `hutang_amount`, `hutang_due_date`, `hutang_description` |
| Investasi | `investasi_asset_type`, `investasi_symbol`, `investasi_action`, `investasi_quantity`, `investasi_lots`, `investasi_price_usd`, `investasi_price_idr`, `investasi_fee`, `investasi_amount_idr`, `investasi_account_name`, `investasi_date`, `investasi_note` |

Setelah diterima, service memetakan field tersebut ke nama standar (`type`, `amount`, `category`, `date`, `account_name`, dan seterusnya) agar controller tidak perlu tahu nama field mentah Gemini.

---

## 5. Fallback model

Urutan kandidat:

```text
1. GEMINI_MODEL (default gemini-3.1-flash-lite)
2. gemini-3.1-flash-lite
3. gemini-3-flash-preview
4. gemini-3.1-flash-lite-preview
```

Duplikat dibuang. Fallback dilakukan bila:

- request gagal tanpa respons, atau
- status HTTP `0`, `404`, `429`, `500`, `502`, `503`, `504`.

Untuk error lain (misalnya `400` karena request tidak valid atau `403` karena key salah), service langsung melempar error agar tidak mencoba model lain tanpa guna.

Pesan error menyertakan status dan detail dari Google, misalnya:

```text
Gemini API (429): Resource has been exhausted...
```

---

## 6. Normalisasi dan aturan domain

Gemini bisa mengembalikan variasi kata. Service merapikannya:

### Transaksi

- `pengeluaran`, `keluar`, `expense`, `beli`, `bayar` → `expense`.
- `pemasukan`, `masuk`, `income`, `gaji`, `terima` → `income`.
- `transfer`, `pindah`, `kirim` → `transfer`.
- Kategori dinormalisasi lewat `normalize_category()`.
- Tanggal harus `YYYY-MM-DD`; jika tidak valid, dipakai tanggal hari ini.
- `missing_fields` ditambah bila tipe, nominal, kategori, tanggal, akun, atau akun tujuan (untuk transfer) tidak ada.

### Akun

- `tunai`, `cash`, `dompet` → `cash`.
- `bank`, `rekening` → `bank`.
- `ewallet`, `e-wallet`, `gopay`, `ovo`, `dana`, `shopeepay` → `ewallet`.
- Selain itu → `cash`.

### Anggaran

- Bulan dinormalisasi ke tanggal 1 bulan tersebut (`YYYY-MM-01`).
- Kategori dan limit wajib.

### Tabungan

- Nama dan target nominal wajib.
- Tanggal target dan catatan opsional.

### Utang/piutang

- `hutang`, `utang`, `payable`, `pinjam`, `berhutang` → `payable`.
- `piutang`, `receivable`, `meminjamkan`, `pinjamkan` → `receivable`.
- Nama orang dan nominal wajib.

### Investasi

- `saham` → `stock`, `kripto` → `crypto`.
- Jika jenis tidak jelas, simbol BTC/ETH/SOL/BNB dianggap kripto; selain itu saham.
- **Jalur AI saat ini membatasi kripto ke BTC, ETH, SOL, BNB.** Simbol kripto lain akan diganti menjadi BTC. Ini berbeda dari portofolio manual yang mendukung 20 koin.
- Saham: akhiran `.JK` dihapus, simbol harus `A-Z0-9` 1–10 karakter, jumlah memakai `lots`.
- Harga saham memakai `investasi_price_idr`; harga kripto memakai `investasi_price_usd`.
- `amount_idr` tidak dipercaya; nominal kas dihitung ulang oleh server saat konfirmasi.

---

## 7. Ambiguitas

Contoh yang sengaja ditandai ambigu:

- "Pinjam 500 ribu" → bisa transaksi atau utang.
- "Beli bitcoin 1 juta" → bisa pengeluaran biasa atau trade kripto.
- Pengguna memilih konteks "tabungan" tetapi ucapan "beli makan 25 ribu".

Jika ambigu:

- `is_ambiguous = true`
- `candidate_intents` berisi domain yang mungkin
- `ambiguity_reason` menjelaskan alasannya
- UI meminta pengguna memilih domain sebelum konfirmasi

Jika pengguna memilih konteks tertentu tetapi Gemini mendeteksi intent lain, service menambahkan kedua intent ke `candidate_intents` dan mengisi alasan konflik.

---

## 8. Endpoint

| Action | Method | Input | Hasil |
|---|---|---|---|
| `ai.parse` | POST | `source_type` (`text`/`voice`), `text`, `context`, file `audio` | `draft_id`, `intent`, `payload`, `message` |
| `ai.confirm` | POST | `draft_id` + field yang dikoreksi | `intent`, `entity_id`, pesan sukses |
| `ai.cancel` | POST | `draft_id` | Draft dibatalkan |

Contoh respons `ai.parse`:

```json
{
  "ok": true,
  "draft_id": 17,
  "intent": "transaksi",
  "is_ambiguous": false,
  "payload": {
    "intent": "transaksi",
    "confidence": 0.93,
    "is_ambiguous": false,
    "candidate_intents": [],
    "missing_fields": [],
    "questions": [],
    "type": "expense",
    "amount": 25000,
    "category": "Makanan",
    "description": "Makan siang",
    "date": "2026-12-15",
    "account_name": "Tunai"
  },
  "message": "Hasil AI siap diperiksa."
}
```

Contoh `ai.confirm`:

```json
{
  "draft_id": 17,
  "account_id": 3,
  "category": "Makanan & Minuman"
}
```

Field yang dikirim di `confirm` menimpa payload draft, sehingga pengguna bisa membetulkan kategori/akun tanpa memanggil Gemini lagi.

---

## 9. Batas dan keamanan

| Batas | Nilai |
|---|---|
| Panjang teks | 4.000 karakter |
| Ukuran audio | 20 MB |
| Tipe input | `text`, `voice` |
| Role | Hanya `user` |
| API key | Hanya di server; tidak pernah dikirim ke browser |
| Penyimpanan audio | Tidak disimpan permanen |
| Data ke Google | Teks/audio dikirim ke `generativelanguage.googleapis.com` |

Catatan:

- Prompt berisi nama-nama akun pengguna. Ini diperlukan agar AI bisa memilih akun, tetapi berarti nama akun ikut terkirim ke Google.
- Jangan memasukkan nomor kartu, password, atau data sensitif lain ke kolom AI.
- `AiController::parse()` menutup session sebelum request jaringan agar pengguna lain tidak tertahan oleh session lock.
- Konfirmasi memakai `SELECT ... FOR UPDATE` sehingga klik ganda tidak menyimpan dua transaksi.

### Temuan TLS yang perlu diperbaiki

Di `GeminiService::extract()` saat ini:

```php
CURLOPT_SSL_VERIFYPEER => false
```

dan pada fallback stream:

```php
'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
```

Artinya koneksi ke Gemini tidak memverifikasi sertifikat server. Ini **tidak diubah** dalam pekerjaan dokumentasi (sesuai instruksi untuk tidak mengubah kode), tetapi dicatat di [AUDIT.md](AUDIT.md) sebagai rekomendasi. Idealnya nilainya `true` seperti pada `YahooFinanceService`, `CryptoService`, dan `MailerService`.

---

## 10. Pengujian

### Cek konfigurasi

```bash
php -r "require 'config/app.php'; var_dump(getenv('GEMINI_API_KEY') !== false && getenv('GEMINI_API_KEY') !== '');"
```

### Uji manual dari dashboard

1. Login sebagai `user`.
2. Buka **Input dengan AI**.
3. Coba teks: `"Makan siang 25 ribu dari kas"`.
4. Periksa draft: tipe, nominal, kategori, akun.
5. Konfirmasi, lalu cek transaksi dan saldo kas.
6. Coba voice note pendek (5–10 detik).
7. Coba kalimat ambigu: `"Pinjam 500 ribu"` dan pastikan UI meminta konfirmasi domain.

### Uji kegagalan

- Kosongkan `GEMINI_API_KEY` sementara → harus muncul pesan konfigurasi, bukan error 500 tanpa penjelasan.
- Gunakan model yang tidak ada → fallback harus mencoba model berikutnya.
- Upload file > 20 MB → ditolak sebelum dikirim ke Google.

---

## 11. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| "GEMINI_API_KEY belum diisi" | Key kosong/placeholder | Isi `.env`, restart PHP. |
| `Gemini API (400)` | Request tidak valid / model tidak mendukung schema | Cek nama model dan struktur request. |
| `Gemini API (403)` | Key salah, API belum aktif, atau billing | Periksa Google AI Studio. |
| `Gemini API (429)` | Kuota/rate limit | Tunggu; fallback model mungkin membantu sementara. |
| Hasil bukan JSON | Model mengembalikan teks | Pastikan `responseMimeType` dan `responseSchema` terkirim. |
| Semua field `missing_fields` | Ucapan terlalu minim | Minta pengguna menulis nominal/akun dengan jelas. |
| Audio ditolak | MIME tidak dikenal atau > 20 MB | Gunakan format yang didukung dan file lebih kecil. |
| Draft tidak bisa dikonfirmasi | Status bukan `pending` atau milik pengguna lain | Pastikan `draft_id` benar dan belum diproses. |
| Transaksi dobel | Klik konfirmasi dua kali | Server mengunci draft; jika tetap terjadi, periksa log dan data. |
| Konfirmasi gagal tetapi draft hilang | Seharusnya tidak terjadi | `revertToPending()` dipanggil pada error; cek log server. |

---

Lanjutkan ke [05 — Integrasi SMTP Email](05-integrasi-smtp-email.md).
