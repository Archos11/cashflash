# 07 — Referensi Tool MCP

Dokumen ini adalah daftar lengkap **24 tool** yang diekspos CashFlash lewat MCP. Untuk cara koneksi dan protokol, baca [06 — Cara Kerja MCP](06-mcp-cara-kerja.md). Untuk panduan per aplikasi (Claude, ChatGPT, Gemini, Cursor), baca [panduan-konektor.md](panduan-konektor.md).

Sumber kebenaran daftar ini adalah `app/Mcp/ToolRegistry.php`. Jika Anda mengubah kode, perbarui tabel di sini.

---

## 1. Ringkasan 24 tool

| # | Tool | Scope | Grup |
|---|---|---|---|
| 1 | `list_accounts` | `finance:read` | Akun |
| 2 | `create_account` | `finance:write` | Akun |
| 3 | `update_account` | `finance:write` | Akun |
| 4 | `archive_account` | `finance:write` | Akun |
| 5 | `list_transactions` | `finance:read` | Transaksi |
| 6 | `get_transaction` | `finance:read` | Transaksi |
| 7 | `create_transaction` | `finance:write` | Transaksi |
| 8 | `update_transaction` | `finance:write` | Transaksi |
| 9 | `delete_transaction` | `finance:write` | Transaksi |
| 10 | `list_budgets` | `finance:read` | Anggaran |
| 11 | `set_budget` | `finance:write` | Anggaran |
| 12 | `copy_budget_previous_month` | `finance:write` | Anggaran |
| 13 | `list_savings` | `finance:read` | Tabungan |
| 14 | `create_saving` | `finance:write` | Tabungan |
| 15 | `contribute_saving` | `finance:write` | Tabungan |
| 16 | `withdraw_saving` | `finance:write` | Tabungan |
| 17 | `purchase_saving` | `finance:write` | Tabungan |
| 18 | `list_debts` | `finance:read` | Utang/piutang |
| 19 | `create_debt` | `finance:write` | Utang/piutang |
| 20 | `record_debt_payment` | `finance:write` | Utang/piutang |
| 21 | `list_investments` | `finance:read` | Investasi |
| 22 | `record_investment_trade` | `finance:write` | Investasi |
| 23 | `get_financial_summary` | `finance:read` | Ringkasan |
| 24 | `list_categories` | `finance:read` | Ringkasan |

Semua nominal memakai **Rupiah (IDR)**, kecuali harga kripto yang memakai **USD** dan harga saham yang memakai **IDR** (masing-masing dijelaskan pada tool investasi).

---

## 2. Cara memanggil tool

### 2.1 Bentuk pesan JSON-RPC

```json
{
  "jsonrpc": "2.0",
  "id": 7,
  "method": "tools/call",
  "params": {
    "name": "create_transaction",
    "arguments": {
      "type": "expense",
      "amount": 25000,
      "account_id": 3,
      "category": "Makanan",
      "description": "Makan siang",
      "occurred_at": "2026-12-15"
    }
  }
}
```

### 2.2 Era handshake (`2025-03-26`, `2025-06-18`, `2025-11-25`)

1. Kirim `initialize`.
2. Simpan header `Mcp-Session-Id`.
3. Kirim `notifications/initialized`.
4. Sertakan `Mcp-Session-Id` di setiap request berikutnya.

### 2.3 Era stateless (`2026-07-28`)

Tidak perlu session. Setiap `tools/call` wajib membawa:

| Lokasi | Nilai |
|---|---|
| Body | `params._meta["io.modelcontextprotocol/protocolVersion"] = "2026-07-28"` |
| Header | `MCP-Protocol-Version: 2026-07-28` |
| Header | `Mcp-Method: tools/call` |
| Header | `Mcp-Name: <nama tool>` |

### 2.4 Bentuk respons sukses

```json
{
  "jsonrpc": "2.0",
  "id": 7,
  "result": {
    "content": [
      { "type": "text", "text": "{\"id\":42,\"message\":\"Transaksi berhasil disimpan dan saldo diperbarui.\"}" }
    ],
    "structuredContent": {
      "id": 42,
      "message": "Transaksi berhasil disimpan dan saldo diperbarui."
    },
    "isError": false
  }
}
```

`content[0].text` adalah JSON string dari data yang sama dengan `structuredContent`. Klien lama membaca teks; klien baru membaca `structuredContent`.

### 2.5 Bentuk respons gagal (kesalahan domain)

```json
{
  "jsonrpc": "2.0",
  "id": 7,
  "result": {
    "content": [
      { "type": "text", "text": "{\"error\":\"Saldo akun tidak mencukupi.\",\"status\":422}" }
    ],
    "isError": true
  }
}
```

Ini **bukan** error JSON-RPC. HTTP tetap `200`; `isError: true` menandakan tool gagal. Error protokol (misalnya argumen tidak valid) memakai kode JSON-RPC `-32602`.

---

## 3. Aturan yang berlaku untuk semua tool

### 3.1 `dry_run`

Setiap tool menerima field tambahan:

```json
{ "dry_run": true }
```

Perilakunya:

- Argumen tetap divalidasi terhadap schema (tipe, field wajib, enum, pola, rentang).
- Field `dry_run` dihapus sebelum handler dipanggil.
- Tidak ada penulisan database dan tidak ada audit `mcp.tool_call`.
- Respons berisi argumen bersih dan pesan bahwa aturan domain belum dijalankan.

`dry_run` **bukan** simulasi hasil. Ia tidak memeriksa saldo, keunikan nama akun, atau ketersediaan dana.

### 3.2 Normalisasi nama tool

Server menerima nama berprefix dan menormalkannya:

```text
cashflash:set_budget
mcp__cashflash__set_budget
kasflow.set_budget
```

Semua di atas menjadi `set_budget`. Prefix `kasflow` dipertahankan untuk kompatibilitas konfigurasi lama.

### 3.3 Kepemilikan data

Setiap tool hanya bekerja pada data milik pengguna pemilik token. Mengirim `id` milik pengguna lain akan menghasilkan `404` (mis. "Transaksi tidak ditemukan."), bukan kebocoran data.

### 3.4 Scope dan role

| Role pengguna | Scope efektif |
|---|---|
| `user` | Sesuai token (`finance:read` dan/atau `finance:write`). |
| `monitor` | Hanya `finance:read`. |
| `admin` | Tidak ada scope keuangan. |

Tool tulis tidak muncul di `tools/list` bila token tidak punya `finance:write`.

### 3.5 Validasi schema

`JsonRpc::validateArguments()` memeriksa field wajib, field tambahan, tipe, `enum`, panjang string, `pattern`, dan batas angka. Contoh pesan:

```text
Missing required argument: amount
Argument account_id must be integer.
Argument occurred_at has an invalid format.
Unknown argument: foo
```

### 3.6 Tanggal dan kategori

- Format tanggal selalu `YYYY-MM-DD`.
- Kategori transaksi dinormalisasi server (mis. `makan` → `Makanan`). Panggil `list_categories` untuk daftar kanonis.

---

## 4. Tool akun (4)

### 4.1 `list_accounts` — baca

Mengembalikan akun aktif (belum diarsipkan) beserta saldo. Panggil ini lebih dulu untuk mendapatkan `account_id`.

Parameter: tidak ada.

Contoh:

```json
{ "name": "list_accounts", "arguments": {} }
```

Hasil:

```json
{
  "accounts": [
    {
      "id": 3,
      "name": "BCA Utama",
      "account_type": "bank",
      "balance": 5250000,
      "reserved_balance": 1000000,
      "account_number": "1234567890",
      "icon": "bank",
      "is_archived": false
    }
  ]
}
```

`balance` adalah saldo total; `reserved_balance` adalah bagian yang terkunci untuk tabungan. Dana yang bisa dipakai = `balance - reserved_balance`.

### 4.2 `create_account` — tulis

Membuat akun kas/bank/e-wallet. Saldo awal (jika > 0) membuat transaksi `opening`, sehingga saldo dan riwayat konsisten.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `name` | string | Ya | 1–100 karakter; unik per pengguna. |
| `account_type` | string | Tidak | `cash`, `bank`, `ewallet`, `other`; default `cash`. |
| `balance` | number | Tidak | ≥ 0; saldo awal dalam IDR. |
| `account_number` | string | Tidak | Maks. 80 karakter. |

Contoh:

```json
{
  "name": "create_account",
  "arguments": {
    "name": "Dompet Digital",
    "account_type": "ewallet",
    "balance": 250000
  }
}
```

Hasil:

```json
{ "id": 8, "message": "Akun berhasil dibuat." }
```

### 4.3 `update_account` — tulis

Mengubah nama, jenis, atau nomor akun. Hanya field yang dikirim yang diubah.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `id` | integer | Ya | ≥ 1. |
| `name` | string | Tidak | 1–100 karakter. |
| `account_type` | string | Tidak | `cash`, `bank`, `ewallet`, `other`. |
| `account_number` | string | Tidak | Maks. 80 karakter. |

Contoh:

```json
{ "name": "update_account", "arguments": { "id": 8, "name": "OVO Utama" } }
```

Hasil:

```json
{ "id": 8, "message": "Akun berhasil diperbarui." }
```

### 4.4 `archive_account` — tulis

Mengarsipkan akun. Akun tidak muncul lagi di daftar aktif, tetapi riwayat tetap ada.

| Parameter | Tipe | Wajib |
|---|---|---|
| `id` | integer | Ya |

Tool ini gagal bila akun masih memiliki transaksi aktif. Arsipkan hanya akun yang sudah tidak dipakai.

---

## 5. Tool transaksi (5)

Jenis transaksi yang ditulis lewat MCP: `income`, `expense`, `transfer`. Jenis `opening`, `lock`, `unlock` dibuat otomatis oleh sistem dan hanya bisa difilter pada `list_transactions`.

### 5.1 `list_transactions` — baca

Mengembalikan transaksi terbaru dengan filter dan paginasi.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `date_from` | string | Tidak | `YYYY-MM-DD`. |
| `date_to` | string | Tidak | `YYYY-MM-DD`. |
| `account_id` | integer | Tidak | ≥ 1. |
| `type` | string | Tidak | `income`, `expense`, `transfer`, `opening`, `lock`, `unlock`. |
| `category` | string | Tidak | Maks. 100 karakter. |
| `limit` | integer | Tidak | 1–500; default 100. |
| `offset` | integer | Tidak | ≥ 0; default 0. |

Contoh:

```json
{
  "name": "list_transactions",
  "arguments": {
    "date_from": "2026-12-01",
    "date_to": "2026-12-31",
    "type": "expense",
    "limit": 50
  }
}
```

Hasil:

```json
{
  "items": [
    {
      "id": 91,
      "type": "expense",
      "category": "Makanan",
      "description": "Makan siang",
      "amount": 25000,
      "account_id": 3,
      "destination_account_id": null,
      "savings_goal_id": null,
      "occurred_at": "2026-12-15",
      "source": "ai_text",
      "account_name": "BCA Utama",
      "destination_account_name": null,
      "savings_goal_name": null
    }
  ],
  "limit": 50,
  "offset": 0
}
```

### 5.2 `get_transaction` — baca

Mengambil satu transaksi berdasarkan ID.

| Parameter | Tipe | Wajib |
|---|---|---|
| `id` | integer | Ya |

Hasil: `{ "transaction": { ... } }` dengan bentuk field yang sama seperti item di atas. Jika tidak ditemukan → `isError` dengan status 404.

### 5.3 `create_transaction` — tulis

Mencatat pemasukan, pengeluaran, atau transfer dan langsung menyesuaikan saldo.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `type` | string | Ya | `income`, `expense`, `transfer`. |
| `amount` | number | Ya | > 0, dalam IDR. |
| `account_id` | integer | Ya | Akun milik pengguna. |
| `destination_account_id` | integer | Untuk transfer | Harus berbeda dari `account_id`. |
| `occurred_at` | string | Tidak | `YYYY-MM-DD`; default hari ini. |
| `category` | string | Tidak | Maks. 100; dinormalisasi. |
| `description` | string | Tidak | Maks. 2.000 karakter. |

Contoh pengeluaran:

```json
{
  "name": "create_transaction",
  "arguments": {
    "type": "expense",
    "amount": 25000,
    "account_id": 3,
    "category": "Makanan",
    "description": "Makan siang",
    "occurred_at": "2026-12-15"
  }
}
```

Contoh transfer:

```json
{
  "name": "create_transaction",
  "arguments": {
    "type": "transfer",
    "amount": 500000,
    "account_id": 3,
    "destination_account_id": 5,
    "description": "Isi saldo e-wallet"
  }
}
```

Hasil:

```json
{ "id": 92, "message": "Transaksi berhasil disimpan dan saldo diperbarui." }
```

Catatan: transaksi yang dibuat lewat MCP diberi `source = "ai_text"`. Ini hanya penanda asal, bukan status AI.

### 5.4 `update_transaction` — tulis

Mengubah transaksi yang sudah ada. Kirim `id` plus field yang berubah saja; server melengkapi field lain dari data lama, lalu menghitung ulang saldo.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `id` | integer | Ya | ≥ 1. |
| `type` | string | Tidak | `income`, `expense`, `transfer`. |
| `amount` | number | Tidak | > 0. |
| `account_id` | integer | Tidak | ≥ 1. |
| `destination_account_id` | integer | Tidak | ≥ 1. |
| `occurred_at` | string | Tidak | `YYYY-MM-DD`. |
| `category` | string | Tidak | Maks. 100. |
| `description` | string | Tidak | Maks. 2.000. |

Contoh:

```json
{
  "name": "update_transaction",
  "arguments": { "id": 92, "amount": 27000, "category": "Makanan & Minuman" }
}
```

### 5.5 `delete_transaction` — tulis

Membatalkan transaksi (*soft delete*) dan membalik efeknya ke saldo. Data tidak hilang permanen agar tetap bisa diaudit.

| Parameter | Tipe | Wajib |
|---|---|---|
| `id` | integer | Ya |

Hasil:

```json
{ "id": 92, "message": "Transaksi dibatalkan dan saldo disesuaikan." }
```

---

## 6. Tool anggaran (3)

### 6.1 `list_budgets` — baca

Mengembalikan anggaran per kategori dan realisasi belanja.

Parameter: tidak ada.

Hasil:

```json
{
  "budgets": [
    { "id": 4, "category": "Makanan", "limit_amount": 2000000, "month": "2026-12-01" }
  ],
  "spending": [
    { "category": "Makanan", "spent": 750000, "month": "2026-12-01" }
  ]
}
```

Bentuk field aktual mengikuti `BudgetModel::listRecentByUser()` dan `listSpendByUser()`.

### 6.2 `set_budget` — tulis

Menetapkan atau mengganti batas anggaran satu kategori untuk satu bulan.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `category` | string | Ya | 1–100 karakter. |
| `limit_amount` | number | Ya | ≥ 0, IDR. |
| `month` | string | Tidak | `YYYY-MM-DD`; tanggal apa pun di bulan target; default bulan berjalan. |

Contoh:

```json
{
  "name": "set_budget",
  "arguments": { "category": "Makanan", "limit_amount": 2000000, "month": "2026-12-01" }
}
```

Hasil:

```json
{ "id": 4, "message": "Anggaran berhasil disimpan." }
```

### 6.3 `copy_budget_previous_month` — tulis

Menyalin semua kategori anggaran dari bulan sebelumnya ke bulan target.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `month` | string | Ya | `YYYY-MM-DD`. |

Hasil:

```json
{ "copied": 5, "message": "5 kategori anggaran disalin dari bulan sebelumnya." }
```

---

## 7. Tool tabungan (5)

### 7.1 `list_savings` — baca

Mengembalikan target tabungan dan alokasi dana terkunci per akun.

Parameter: tidak ada.

Hasil:

```json
{
  "savings": [
    {
      "id": 2,
      "name": "Laptop",
      "target_amount": 15000000,
      "current_amount": 5000000,
      "target_date": "2027-06-30",
      "notes": "Upgrade kerja",
      "status": "active"
    }
  ],
  "allocations": [
    { "savings_goal_id": 2, "account_id": 3, "account_name": "BCA Utama", "locked_amount": 5000000 }
  ]
}
```

### 7.2 `create_saving` — tulis

Membuat target tabungan baru.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `name` | string | Ya | 1–120 karakter. |
| `target_amount` | number | Ya | > 0, IDR. |
| `target_date` | string | Tidak | `YYYY-MM-DD`. |
| `notes` | string | Tidak | Teks bebas. |

Hasil: `{ "id": 2, "message": "Target tabungan dibuat." }`

### 7.3 `contribute_saving` — tulis

Memindahkan dana dari saldo akun ke tabungan (dana menjadi terkunci).

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `id` | integer | Ya | ID target tabungan. |
| `account_id` | integer | Ya | Akun sumber. |
| `amount` | number | Ya | > 0. |

Efek: `akun.saldo_terkunci` bertambah dan dibuat transaksi `lock`. Saldo total tidak berubah, tetapi dana tidak bisa dipakai.

### 7.4 `withdraw_saving` — tulis

Menarik dana dari tabungan kembali ke akun.

| Parameter | Tipe | Wajib |
|---|---|---|
| `id` | integer | Ya |
| `account_id` | integer | Ya |
| `amount` | number | Ya |

Efek: dana terkunci berkurang dan dibuat transaksi `unlock`. Penarikan melebihi dana terkunci di akun tersebut akan ditolak.

### 7.5 `purchase_saving` — tulis

Menandai target tabungan sebagai dibeli/dipakai. Nominal yang dipakai adalah `target_amount`; kelebihan dana tetap tersimpan di tabungan.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `id` | integer | Ya | Target harus sudah memiliki dana cukup. |

Tool ini membuat transaksi `purchase` dan memperbarui status target. Tidak perlu `account_id` karena sumber dana sudah jelas dari alokasi tabungan.

---

## 8. Tool utang/piutang (3)

### 8.1 `list_debts` — baca

Mengembalikan daftar utang (`payable`) dan piutang (`receivable`) beserta sisa dan status.

Parameter: tidak ada.

Hasil:

```json
{
  "debts": [
    {
      "id": 5,
      "debt_type": "payable",
      "person_name": "Budi",
      "description": "Pinjaman renovasi",
      "total_amount": 1000000,
      "remaining_amount": 400000,
      "due_date": "2026-12-31",
      "status": "active"
    }
  ]
}
```

### 8.2 `create_debt` — tulis

Mencatat utang atau piutang baru.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `debt_type` | string | Tidak | `payable` (utang) atau `receivable` (piutang); default `payable`. |
| `person_name` | string | Ya | 1–120 karakter. |
| `description` | string | Tidak | Maks. 2.000. |
| `total_amount` | number | Ya | > 0, IDR. |
| `due_date` | string | Tidak | `YYYY-MM-DD`. |

Hasil: `{ "id": 5, "message": "Hutang/piutang dicatat." }`

### 8.3 `record_debt_payment` — tulis

Mencatat pembayaran utang atau penerimaan piutang. Tool ini juga membuat transaksi kas:

- `payable` → pengeluaran (`expense`) dari akun.
- `receivable` → pemasukan (`income`) ke akun.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `id` | integer | Ya | ID utang/piutang. |
| `account_id` | integer | Ya | Akun kas yang dipakai. |
| `amount` | number | Ya | > 0; tidak boleh melebihi sisa. |

Hasil: `{ "message": "Pembayaran berhasil dicatat." }`

---

## 9. Tool investasi (2)

### 9.1 `list_investments` — baca

Mengembalikan aset kripto/saham yang dimiliki dan 100 trade terakhir.

Parameter: tidak ada.

Hasil:

```json
{
  "assets": [
    {
      "id": 12,
      "wallet_id": null,
      "asset_type": "crypto",
      "symbol": "BTC",
      "name": "Bitcoin",
      "quantity": 0.05,
      "average_buy_price": 95000,
      "average_buy_price_usd": 95000,
      "currency": "USD",
      "coingecko_id": "bitcoin"
    }
  ],
  "trades": [
    {
      "id": 31,
      "investment_asset_id": 12,
      "asset_type": "crypto",
      "symbol": "BTC",
      "side": "buy",
      "quantity": 0.01,
      "price": 100000,
      "price_usd": 100000,
      "fee": 2,
      "currency": "USD",
      "realized_pnl": null,
      "traded_at": "2026-12-10",
      "source": "ai_text"
    }
  ]
}
```

Catatan: `average_buy_price` untuk kripto dalam USD, untuk saham dalam IDR. `quantity` saham disimpan dalam jumlah lembar (1 lot = 100 lembar).

### 9.2 `record_investment_trade` — tulis

Mencatat beli/jual kripto atau saham dan menyesuaikan saldo kas.

| Parameter | Tipe | Wajib | Aturan |
|---|---|---|---|
| `asset_type` | string | Ya | `crypto` atau `stock`. |
| `side` | string | Ya | `buy` atau `sell`. |
| `account_id` | integer | Ya | Akun kas sumber/penerima. |
| `symbol` | string | Ya | Mis. `BTC`, `BBCA`. |
| `quantity` | number | Kripto | > 0; satuan koin. |
| `lots` | integer | Saham | ≥ 1; 1 lot = 100 lembar. |
| `price` | number | Ya (domain) | Harga per unit: USD untuk kripto, IDR untuk saham. |
| `fee` | number | Tidak | ≥ 0, mata uang sama dengan harga. |
| `amount_idr` | number | Tidak | **Diabaikan/deprecated**; nominal kas dihitung server. |
| `trade_date` | string | Tidak | `YYYY-MM-DD`; default hari ini. |
| `wallet_id` | integer | Tidak | Dompet kripto opsional. |
| `name` | string | Tidak | Nama aset saham; default simbol. |

Schema mewajibkan `asset_type`, `side`, `account_id`, dan `symbol`. Namun aturan domain tetap memerlukan `price` serta `quantity` (kripto) atau `lots` (saham); tanpa itu tool mengembalikan `isError`.

Contoh beli kripto:

```json
{
  "name": "record_investment_trade",
  "arguments": {
    "asset_type": "crypto",
    "side": "buy",
    "account_id": 3,
    "symbol": "BTC",
    "quantity": 0.001,
    "price": 104500,
    "fee": 1.5,
    "trade_date": "2026-12-15"
  }
}
```

Contoh beli saham:

```json
{
  "name": "record_investment_trade",
  "arguments": {
    "asset_type": "stock",
    "side": "buy",
    "account_id": 3,
    "symbol": "BBCA",
    "lots": 2,
    "price": 9800,
    "fee": 15000,
    "trade_date": "2026-12-15"
  }
}
```

Hasil:

```json
{
  "asset_id": 12,
  "trade_id": 31,
  "message": "Transaksi investasi dicatat."
}
```

Perhitungan kas:

```text
Kripto: (quantity × price + fee) × USD_IDR_RATE    (beli)
        (quantity × price - fee) × USD_IDR_RATE    (jual)
Saham:  (lembar × price + fee)                      (beli)
        (lembar × price - fee)                      (jual)
```

Server memakai `USD_IDR_RATE` dari `.env`, bukan nilai dari klien. Untuk kripto, hanya 20 simbol di `CryptoService::SUPPORTED_COINS` yang diterima.

---

## 10. Tool ringkasan dan kategori (2)

### 10.1 `get_financial_summary` — baca

Ringkasan cepat seluruh keuangan:

```json
{
  "accounts": 3,
  "balance": 12500000,
  "available_balance": 9000000,
  "income_month": 8000000,
  "expense_month": 3500000,
  "currency": "IDR"
}
```

| Field | Arti |
|---|---|
| `accounts` | Jumlah akun aktif. |
| `balance` | Total saldo semua akun. |
| `available_balance` | Saldo dikurangi dana terkunci tabungan. |
| `income_month` | Pemasukan bulan berjalan. |
| `expense_month` | Pengeluaran bulan berjalan. |

Panggil tool ini setelah koneksi untuk memastikan token bekerja.

### 10.2 `list_categories` — baca

Mengembalikan kategori kanonis dan jenis transaksi yang bisa ditulis:

```json
{
  "categories": ["Makanan", "Minuman", "Transportasi", "Tagihan", "Investasi", "Gaji", "Belanja", "Lainnya"],
  "transaction_types": ["income", "expense", "transfer"],
  "currency": "IDR"
}
```

Gunakan hasil tool ini sebelum menulis transaksi agar kategori tidak salah eja. Server tetap menormalkan kategori, tetapi menulis nama kanonis membuat laporan lebih konsisten.

---

## 11. Contoh alur lengkap

### 11.1 Mencatat pengeluaran dari nol

```text
1. tools/call list_accounts
   → pilih account_id yang benar

2. tools/call list_categories
   → pilih kategori kanonis

3. tools/call create_transaction
   { type: "expense", amount: 25000, account_id: 3, category: "Makanan", description: "Makan siang" }

4. tools/call get_financial_summary
   → pastikan expense_month bertambah
```

### 11.2 Menabung

```text
1. create_saving { name: "Laptop", target_amount: 15000000 }
   → id = 2

2. contribute_saving { id: 2, account_id: 3, amount: 500000 }
   → saldo terkunci bertambah

3. list_savings
   → current_amount bertambah

4. purchase_saving { id: 2 }
   → target ditandai dibeli saat dana cukup
```

### 11.3 Mengubah kesalahan pencatatan

```text
1. list_transactions { date_from: "2026-12-15", type: "expense" }
   → temukan id transaksi yang salah

2. update_transaction { id: 92, amount: 27000 }

3. Bila transaksi sama sekali tidak boleh ada:
   delete_transaction { id: 92 }
```

### 11.4 Mencatat investasi dan memeriksa dampaknya

```text
1. list_accounts → account_id sumber dana
2. record_investment_trade { asset_type: "crypto", side: "buy", account_id: 3, symbol: "BTC", quantity: 0.001, price: 104500 }
3. list_investments → cek aset dan trade
4. get_financial_summary → cek saldo dan pengeluaran bulan ini
```

---

## 12. Ringkasan parameter (tabel cepat)

| Tool | Parameter wajib | Parameter opsional |
|---|---|---|
| `list_accounts` | — | — |
| `create_account` | `name` | `account_type`, `balance`, `account_number` |
| `update_account` | `id` | `name`, `account_type`, `account_number` |
| `archive_account` | `id` | — |
| `list_transactions` | — | `date_from`, `date_to`, `account_id`, `type`, `category`, `limit`, `offset` |
| `get_transaction` | `id` | — |
| `create_transaction` | `type`, `amount`, `account_id` | `destination_account_id`, `occurred_at`, `category`, `description` |
| `update_transaction` | `id` | `type`, `amount`, `account_id`, `destination_account_id`, `occurred_at`, `category`, `description` |
| `delete_transaction` | `id` | — |
| `list_budgets` | — | — |
| `set_budget` | `category`, `limit_amount` | `month` |
| `copy_budget_previous_month` | `month` | — |
| `list_savings` | — | — |
| `create_saving` | `name`, `target_amount` | `target_date`, `notes` |
| `contribute_saving` | `id`, `account_id`, `amount` | — |
| `withdraw_saving` | `id`, `account_id`, `amount` | — |
| `purchase_saving` | `id` | — |
| `list_debts` | — | — |
| `create_debt` | `person_name`, `total_amount` | `debt_type`, `description`, `due_date` |
| `record_debt_payment` | `id`, `account_id`, `amount` | — |
| `list_investments` | — | — |
| `record_investment_trade` | `asset_type`, `side`, `account_id`, `symbol` (+ `quantity`/`lots`, `price` menurut domain) | `fee`, `amount_idr`, `trade_date`, `wallet_id`, `name` |
| `get_financial_summary` | — | — |
| `list_categories` | — | — |

Semua tool juga menerima `dry_run` (boolean, opsional).

---

## 13. Tips menulis prompt untuk AI

Agar agent memanggil tool dengan benar:

1. **Sebutkan nominal dan akun.** "Catat pengeluaran 25.000 dari BCA" lebih baik daripada "catat makan siang".
2. **Minta agent membaca sebelum menulis.** Instruksi server sudah menyuruh `list_accounts` dan `list_categories` lebih dulu.
3. **Minta konfirmasi untuk operasi destruktif.** `delete_transaction` dan `archive_account` sebaiknya dikonfirmasi ke pengguna.
4. **Jangan pernah meminta AI mengirim token.** Token cukup ada di konfigurasi klien.
5. **Untuk transaksi massal, gunakan `dry_run` dulu** agar bentuk argumen benar sebelum eksekusi.

Contoh prompt:

> Panggil `list_accounts` dan `list_categories`. Lalu catat pengeluaran 25.000 rupiah untuk makan siang hari ini dari akun BCA Utama. Setelah itu panggil `get_financial_summary` dan tunjukkan saldo serta pengeluaran bulan ini. Jangan mengubah transaksi lain.

---

## 14. Batasan referensi ini

- Daftar dan schema diambil dari `ToolRegistry.php`. Pesan hasil (`message`) dan bentuk data berasal dari model masing-masing; bisa berubah bila model diubah.
- Tool tidak menyediakan fitur hapus permanen, ekspor CSV, berita, atau harga pasar. Fitur tersebut hanya ada di API web/dashboard.
- Tidak ada tool untuk mengelola pengguna, peran, atau laporan pemantau. Itu memang di luar cakupan MCP keuangan.
- Semua operasi tulis dicatat di `log_aktivitas` sebagai `mcp.tool_call`, kecuali `dry_run`.

Kembali ke [06 — Cara Kerja MCP](06-mcp-cara-kerja.md) atau lanjut ke [08 — Deployment & Operasional](08-deployment-dan-operasional.md).
