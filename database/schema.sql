-- Skema database PostgreSQL CashFlash (14 tabel inti berbahasa Indonesia).
-- Fungsi: Mendefinisikan seluruh tabel, indeks, dan constraint untuk aplikasi keuangan multiuser.
-- Terhubung dengan: app/bootstrap.php (koneksi DB PDO), public/api.php, bin/create-admin.php.

BEGIN;

-- === TABEL INTI PENGGUNA & AKUN ===
-- Tabel pengguna: menimpan data akun (user, monitor, admin) dengan autentikasi email/password.
CREATE TABLE IF NOT EXISTS pengguna (
    id_pengguna BIGSERIAL PRIMARY KEY,
    nama VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    kata_sandi_hash TEXT NOT NULL,
    peran VARCHAR(20) NOT NULL CHECK (peran IN ('user', 'monitor', 'admin')),
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'suspended')),
    terkunci_sampai TIMESTAMPTZ,
    login_terakhir_pada TIMESTAMPTZ,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_pengguna_peran_status ON pengguna(peran, status);

-- Tabel akun: rekening kas/bank/ewallet milik pengguna dengan saldo aktif dan terkunci.
CREATE TABLE IF NOT EXISTS akun (
    id_akun BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    nama VARCHAR(100) NOT NULL,
    jenis_akun VARCHAR(30) NOT NULL DEFAULT 'cash' CHECK (jenis_akun IN ('cash', 'bank', 'ewallet', 'other')),
    saldo NUMERIC(18,2) NOT NULL DEFAULT 0,
    saldo_terkunci NUMERIC(18,2) NOT NULL DEFAULT 0,
    nomor_akun VARCHAR(80),
    ikon VARCHAR(60) NOT NULL DEFAULT 'bi-wallet2',
    diarsipkan BOOLEAN NOT NULL DEFAULT FALSE,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE (id_pengguna, nama),
    CHECK (saldo_terkunci >= 0),
    CHECK (saldo >= saldo_terkunci)
);
CREATE INDEX IF NOT EXISTS idx_akun_pengguna ON akun(id_pengguna);

-- === TABEL TRANSAKSI & ANGGARAN ===
-- Tabel tabungan: target dana tabungan dengan nominal terkumpul dan status.
CREATE TABLE IF NOT EXISTS tabungan (
    id_tabungan BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_akun BIGINT REFERENCES akun(id_akun) ON DELETE SET NULL,
    nama VARCHAR(120) NOT NULL,
    target_nominal NUMERIC(18,2) NOT NULL CHECK (target_nominal > 0),
    nominal_terkumpul NUMERIC(18,2) NOT NULL DEFAULT 0 CHECK (nominal_terkumpul >= 0),
    target_tanggal DATE,
    catatan TEXT,
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'completed', 'paused')),
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_tabungan_pengguna_status ON tabungan(id_pengguna, status);

-- Tabel transaksi: catatan pemasukan, pengeluaran, transfer, dan mutasi tabungan.
CREATE TABLE IF NOT EXISTS transaksi (
    id_transaksi BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    jenis VARCHAR(20) NOT NULL CHECK (jenis IN ('income', 'expense', 'transfer', 'opening', 'lock', 'unlock', 'purchase')),
    kategori VARCHAR(100) NOT NULL DEFAULT 'Lainnya',
    keterangan TEXT,
    nominal NUMERIC(18,2) NOT NULL CHECK (nominal > 0),
    id_akun BIGINT REFERENCES akun(id_akun) ON DELETE RESTRICT,
    id_akun_tujuan BIGINT REFERENCES akun(id_akun) ON DELETE RESTRICT,
    tanggal DATE NOT NULL DEFAULT CURRENT_DATE,
    sumber VARCHAR(20) NOT NULL DEFAULT 'manual' CHECK (sumber IN ('manual', 'ai_text', 'ai_voice', 'import')),
    dihapus_pada TIMESTAMPTZ,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    id_tabungan BIGINT REFERENCES tabungan(id_tabungan) ON DELETE SET NULL,
    -- Transaksi pembayaran hutang/piutang tidak boleh diedit/dibatalkan langsung.
    id_hutang_piutang BIGINT,
    CHECK (jenis = 'purchase' OR id_akun IS NOT NULL),
    CHECK ((jenis = 'transfer' AND id_akun_tujuan IS NOT NULL AND id_akun_tujuan <> id_akun) OR (jenis <> 'transfer' AND id_akun_tujuan IS NULL))
);
CREATE INDEX IF NOT EXISTS idx_transaksi_pengguna_tanggal ON transaksi(id_pengguna, tanggal DESC) WHERE dihapus_pada IS NULL;
CREATE INDEX IF NOT EXISTS idx_transaksi_pengguna_jenis ON transaksi(id_pengguna, jenis) WHERE dihapus_pada IS NULL;
CREATE INDEX IF NOT EXISTS idx_transaksi_tabungan ON transaksi(id_pengguna, id_tabungan) WHERE dihapus_pada IS NULL;

-- Tabel draft_ai: antrian draft transaksi dari AI Gemini sebelum dikonfirmasi pengguna.
CREATE TABLE IF NOT EXISTS draft_ai (
    id_draft_ai BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    sumber VARCHAR(20) NOT NULL CHECK (sumber IN ('text', 'voice')),
    teks_asli TEXT,
    muatan JSONB NOT NULL,
    field_kurang JSONB NOT NULL DEFAULT '[]'::jsonb,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'confirmed', 'cancelled')),
    id_entitas BIGINT,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    niat VARCHAR(40) NOT NULL DEFAULT 'transaksi',
    konteks_pilihan VARCHAR(40),
    konflik_konteks BOOLEAN NOT NULL DEFAULT FALSE
);
CREATE INDEX IF NOT EXISTS idx_draft_ai_pengguna_status ON draft_ai(id_pengguna, status, dibuat_pada DESC);

-- Tabel anggaran: batas nominal pengeluaran bulanan per kategori.
CREATE TABLE IF NOT EXISTS anggaran (
    id_anggaran BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    bulan DATE NOT NULL,
    kategori VARCHAR(100) NOT NULL,
    batas_nominal NUMERIC(18,2) NOT NULL CHECK (batas_nominal >= 0),
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(id_pengguna, bulan, kategori)
);
CREATE INDEX IF NOT EXISTS idx_anggaran_pengguna_bulan ON anggaran(id_pengguna, bulan DESC);

-- Tabel hutang_piutang: catatan hutang (payable) dan piutang (receivable) dengan jatuh tempo.
CREATE TABLE IF NOT EXISTS hutang_piutang (
    id_hutang_piutang BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    jenis_hutang VARCHAR(20) NOT NULL CHECK (jenis_hutang IN ('payable', 'receivable')),
    nama_orang VARCHAR(120) NOT NULL,
    keterangan TEXT,
    total_nominal NUMERIC(18,2) NOT NULL CHECK (total_nominal > 0),
    sisa_nominal NUMERIC(18,2) NOT NULL CHECK (sisa_nominal >= 0 AND sisa_nominal <= total_nominal),
    jatuh_tempo DATE,
    status VARCHAR(20) NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'settled', 'overdue')),
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_hutang_piutang_pengguna ON hutang_piutang(id_pengguna, status, jatuh_tempo);

-- === TABEL PEMANTAU & LAPORAN ===
-- Tabel hubungan_pemantau: relasi antara pemilik akun dan pemantau via kode undangan 10 karakter.
CREATE TABLE IF NOT EXISTS hubungan_pemantau (
    id_hubungan_pemantau BIGSERIAL PRIMARY KEY,
    id_pemilik BIGINT REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_pemantau BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    kode_undangan VARCHAR(16) NOT NULL UNIQUE,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'active', 'revoked')),
    terhubung_pada TIMESTAMPTZ,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CHECK (id_pemilik IS NULL OR id_pemilik <> id_pemantau)
);
CREATE INDEX IF NOT EXISTS idx_hubungan_pemantau_pemilik ON hubungan_pemantau(id_pemilik, status);
CREATE INDEX IF NOT EXISTS idx_hubungan_pemantau_pemantau ON hubungan_pemantau(id_pemantau, status);
CREATE UNIQUE INDEX IF NOT EXISTS unik_pemantau_satu_pemilik ON hubungan_pemantau(id_pemantau) WHERE status = 'active' AND id_pemilik IS NOT NULL;

-- Tabel laporan: laporan kejanggalan transaksi yang dibuat pemantau, menunggu verifikasi admin.
CREATE TABLE IF NOT EXISTS laporan (
    id_laporan BIGSERIAL PRIMARY KEY,
    id_hubungan_pemantau BIGINT NOT NULL REFERENCES hubungan_pemantau(id_hubungan_pemantau) ON DELETE CASCADE,
    id_pemilik BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_pelapor BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_transaksi BIGINT REFERENCES transaksi(id_transaksi) ON DELETE SET NULL,
    kategori VARCHAR(50) NOT NULL DEFAULT 'transaction_check',
    judul VARCHAR(160) NOT NULL,
    keterangan TEXT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'awaiting_evidence' CHECK (status IN ('awaiting_evidence', 'under_review', 'resolved', 'rejected')),
    catatan_admin TEXT,
    id_auditor BIGINT REFERENCES pengguna(id_pengguna) ON DELETE SET NULL,
    diaudit_pada TIMESTAMPTZ,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_laporan_pemilik_status ON laporan(id_pemilik, status, dibuat_pada DESC);
CREATE INDEX IF NOT EXISTS idx_laporan_pelapor ON laporan(id_pelapor, dibuat_pada DESC);

-- Tabel bukti_laporan: file bukti struk/dokumen yang diunggah pemilik atas laporan pemantau.
CREATE TABLE IF NOT EXISTS bukti_laporan (
    id_bukti_laporan BIGSERIAL PRIMARY KEY,
    id_laporan BIGINT NOT NULL REFERENCES laporan(id_laporan) ON DELETE CASCADE,
    id_pengunggah BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    nama_asli VARCHAR(255) NOT NULL,
    nama_simpan VARCHAR(255) NOT NULL UNIQUE,
    jenis_mime VARCHAR(100) NOT NULL,
    ukuran_file BIGINT NOT NULL CHECK (ukuran_file > 0),
    catatan TEXT,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_bukti_laporan_laporan ON bukti_laporan(id_laporan, dibuat_pada);

-- === TABEL LOG & INVESTASI ===
-- Tabel log_aktivitas: jejak audit semua aksi pengguna untuk keperluan forensik.
CREATE TABLE IF NOT EXISTS log_aktivitas (
    id_log_aktivitas BIGSERIAL PRIMARY KEY,
    id_pelaku BIGINT REFERENCES pengguna(id_pengguna) ON DELETE SET NULL,
    aksi VARCHAR(100) NOT NULL,
    jenis_entitas VARCHAR(60),
    id_entitas BIGINT,
    metadata JSONB NOT NULL DEFAULT '{}'::jsonb,
    alamat_ip INET,
    agen_pengguna VARCHAR(500),
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_log_aktivitas_pelaku ON log_aktivitas(id_pelaku, dibuat_pada DESC);
CREATE INDEX IF NOT EXISTS idx_log_aktivitas_aksi ON log_aktivitas(aksi, dibuat_pada DESC);

-- Pembatas laju login/OTPberbasis hash IP/email (tanpa menyimpan identitas plaintext).
CREATE TABLE IF NOT EXISTS auth_rate_limits (
    cache_key VARCHAR(64) PRIMARY KEY,
    attempts INTEGER NOT NULL DEFAULT 0,
    window_start TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_auth_rate_limits_window ON auth_rate_limits(window_start);

-- Tabel dompet_kripto: alamat publik wallet watch-only (tanpa private key).
CREATE TABLE IF NOT EXISTS dompet_kripto (
    id_dompet_kripto BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    jaringan VARCHAR(40) NOT NULL,
    alamat VARCHAR(180) NOT NULL,
    label VARCHAR(100) NOT NULL DEFAULT 'Watch-only wallet',
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(id_pengguna, jaringan, alamat)
);
CREATE INDEX IF NOT EXISTS idx_dompet_kripto_pengguna ON dompet_kripto(id_pengguna);

-- Dua tabel ini menyatukan posisi kripto dan saham tanpa menambah jumlah tabel.
-- Tabel aset_investasi: posisi kepemilikan kripto dan saham dengan harga beli rata-rata.
CREATE TABLE IF NOT EXISTS aset_investasi (
    id_aset_investasi BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_dompet_kripto BIGINT REFERENCES dompet_kripto(id_dompet_kripto) ON DELETE SET NULL,
    cakupan_dompet BIGINT GENERATED ALWAYS AS (COALESCE(id_dompet_kripto, 0)) STORED,
    jenis_aset VARCHAR(20) NOT NULL CHECK (jenis_aset IN ('crypto', 'stock')),
    simbol VARCHAR(20) NOT NULL,
    simbol_yahoo VARCHAR(24),
    simbol_tradingview VARCHAR(40),
    nama VARCHAR(100) NOT NULL,
    jumlah_unit NUMERIC(28,12) NOT NULL DEFAULT 0 CHECK (jumlah_unit >= 0),
    harga_beli_rata NUMERIC(24,10) NOT NULL DEFAULT 0 CHECK (harga_beli_rata >= 0),
    mata_uang VARCHAR(8) NOT NULL CHECK (mata_uang IN ('IDR', 'USD')),
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    diperbarui_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    UNIQUE(id_pengguna, cakupan_dompet, jenis_aset, simbol)
);
CREATE INDEX IF NOT EXISTS idx_aset_investasi_pengguna ON aset_investasi(id_pengguna, jenis_aset);

-- Tabel transaksi_investasi: riwayat jual/beli aset kripto dan saham yang memengaruhi saldo kas.
CREATE TABLE IF NOT EXISTS transaksi_investasi (
    id_transaksi_investasi BIGSERIAL PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    id_aset_investasi BIGINT NOT NULL REFERENCES aset_investasi(id_aset_investasi) ON DELETE CASCADE,
    id_akun BIGINT NOT NULL REFERENCES akun(id_akun) ON DELETE RESTRICT,
    id_transaksi_kas BIGINT NOT NULL REFERENCES transaksi(id_transaksi) ON DELETE RESTRICT,
    sisi VARCHAR(10) NOT NULL CHECK (sisi IN ('buy', 'sell')),
    jumlah_unit NUMERIC(28,12) NOT NULL CHECK (jumlah_unit > 0),
    harga_satuan NUMERIC(24,10) NOT NULL CHECK (harga_satuan > 0),
    biaya NUMERIC(24,10) NOT NULL DEFAULT 0 CHECK (biaya >= 0),
    mata_uang VARCHAR(8) NOT NULL CHECK (mata_uang IN ('IDR', 'USD')),
    untung_rugi_realisasi NUMERIC(24,10),
    sumber VARCHAR(20) NOT NULL DEFAULT 'manual' CHECK (sumber IN ('manual', 'ai_text', 'ai_voice')),
    dilakukan_pada TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    catatan TEXT,
    dibuat_pada TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_transaksi_investasi_pengguna ON transaksi_investasi(id_pengguna, dilakukan_pada DESC);
CREATE INDEX IF NOT EXISTS idx_transaksi_investasi_aset ON transaksi_investasi(id_aset_investasi, dilakukan_pada DESC);

-- === MCP (MODEL CONTEXT PROTOCOL) ===
-- Klien OAuth 2.1 terdaftar (DCR, CIMD, atau didaftarkan manual).
CREATE TABLE IF NOT EXISTS mcp_oauth_clients (
    client_id TEXT PRIMARY KEY,
    client_secret_hash TEXT,
    client_name VARCHAR(200) NOT NULL DEFAULT '',
    client_type VARCHAR(20) NOT NULL DEFAULT 'dcr' CHECK (client_type IN ('dcr', 'cimd', 'pre')),
    metadata_url TEXT,
    redirect_uris JSONB NOT NULL DEFAULT '[]'::jsonb,
    grant_types JSONB NOT NULL DEFAULT '["authorization_code", "refresh_token"]'::jsonb,
    response_types JSONB NOT NULL DEFAULT '["code"]'::jsonb,
    token_endpoint_auth_method VARCHAR(40) NOT NULL DEFAULT 'none',
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Authorization code sekali pakai dengan PKCE S256.
CREATE TABLE IF NOT EXISTS mcp_oauth_codes (
    code_hash VARCHAR(64) PRIMARY KEY,
    client_id TEXT NOT NULL REFERENCES mcp_oauth_clients(client_id) ON DELETE CASCADE,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    redirect_uri TEXT NOT NULL,
    scopes TEXT NOT NULL,
    code_challenge VARCHAR(128) NOT NULL,
    code_challenge_method VARCHAR(10) NOT NULL DEFAULT 'S256',
    resource TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    used_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

-- Access & refresh token OAuth. Token mentah tidak pernah disimpan.
CREATE TABLE IF NOT EXISTS mcp_oauth_tokens (
    token_hash VARCHAR(64) PRIMARY KEY,
    refresh_hash VARCHAR(64) UNIQUE,
    client_id TEXT NOT NULL REFERENCES mcp_oauth_clients(client_id) ON DELETE CASCADE,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    scopes TEXT NOT NULL,
    resource TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    refresh_expires_at TIMESTAMPTZ,
    revoked_at TIMESTAMPTZ,
    last_used_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_mcp_oauth_tokens_user ON mcp_oauth_tokens(id_pengguna, created_at DESC);

-- Personal Access Token untuk klien API/CLI (Claude Code, Cursor, Responses API).
CREATE TABLE IF NOT EXISTS mcp_personal_tokens (
    token_hash VARCHAR(64) PRIMARY KEY,
    token_prefix VARCHAR(16) NOT NULL,
    label VARCHAR(120) NOT NULL,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    scopes TEXT NOT NULL,
    expires_at TIMESTAMPTZ,
    revoked_at TIMESTAMPTZ,
    last_used_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_mcp_personal_tokens_user ON mcp_personal_tokens(id_pengguna, created_at DESC);

-- Sesi Streamable HTTP untuk era protokol handshake (Mcp-Session-Id).
CREATE TABLE IF NOT EXISTS mcp_sessions (
    session_hash VARCHAR(64) PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    client_id TEXT,
    scopes TEXT NOT NULL,
    principal TEXT NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_mcp_sessions_expiry ON mcp_sessions(expires_at);

-- === FUNGSI QUERY (sinkron dengan 005_functions.sql) ===
-- 1. Rekap pengeluaran anggaran per bulan & kategori untuk 23 bulan terakhir.
CREATE OR REPLACE FUNCTION fn_anggaran_spend_per_bulan(p_user BIGINT)
RETURNS TABLE (month DATE, category VARCHAR(100), spent NUMERIC)
LANGUAGE sql
STABLE
AS $$
    SELECT date_trunc('month', t.tanggal)::date,
           t.kategori,
           SUM(CASE
                   WHEN t.jenis = 'expense' THEN t.nominal
                   WHEN t.jenis = 'income' AND t.kategori = 'Investasi' THEN -t.nominal
                   ELSE 0
               END)
    FROM transaksi t
    WHERE t.id_pengguna = $1
      AND t.dihapus_pada IS NULL
      AND t.tanggal >= (date_trunc('month', CURRENT_DATE) - INTERVAL '23 months')::date
    GROUP BY date_trunc('month', t.tanggal)::date, t.kategori
    ORDER BY 1 DESC, 2
$$;

-- 2. Alokasi dana terkunci per target tabungan dan akun.
CREATE OR REPLACE FUNCTION fn_tabungan_alokasi_per_akun(p_user BIGINT)
RETURNS TABLE (
    savings_goal_id BIGINT,
    account_id BIGINT,
    account_name VARCHAR(100),
    locked_amount NUMERIC
)
LANGUAGE sql
STABLE
AS $$
    SELECT t.id_tabungan,
           t.id_akun,
           a.nama,
           SUM(CASE
                   WHEN t.jenis = 'lock' THEN t.nominal
                   WHEN t.jenis = 'unlock' THEN -t.nominal
                   ELSE 0
               END)
    FROM transaksi t
    JOIN akun a ON a.id_akun = t.id_akun
    WHERE t.id_pengguna = $1
      AND t.dihapus_pada IS NULL
      AND t.id_tabungan IS NOT NULL
      AND t.jenis IN ('lock', 'unlock')
    GROUP BY t.id_tabungan, t.id_akun, a.nama
    HAVING SUM(CASE
                   WHEN t.jenis = 'lock' THEN t.nominal
                   WHEN t.jenis = 'unlock' THEN -t.nominal
                   ELSE 0
               END) > 0
    ORDER BY 3
$$;

-- 3. Daftar laporan milik pengguna beserta jumlah bukti.
CREATE OR REPLACE FUNCTION fn_laporan_pemilik_dengan_bukti(p_user BIGINT)
RETURNS TABLE (
    id BIGINT,
    title VARCHAR(160),
    description TEXT,
    status VARCHAR(30),
    admin_note TEXT,
    created_at TIMESTAMPTZ,
    reporter_name VARCHAR(120),
    evidence_count BIGINT
)
LANGUAGE sql
STABLE
AS $$
    SELECT r.id_laporan,
           r.judul,
           r.keterangan,
           r.status,
           r.catatan_admin,
           r.dibuat_pada,
           u.nama,
           COUNT(re.id_bukti_laporan)
    FROM laporan r
    JOIN pengguna u ON u.id_pengguna = r.id_pelapor
    LEFT JOIN bukti_laporan re ON re.id_laporan = r.id_laporan
    WHERE r.id_pemilik = $1
    GROUP BY r.id_laporan, u.nama
    ORDER BY r.dibuat_pada DESC
$$;

-- 4. Daftar transaksi terbaru lengkap dengan nama akun & target tabungan.
CREATE OR REPLACE FUNCTION fn_transaksi_terbaru(p_user BIGINT, p_limit INTEGER DEFAULT 150)
RETURNS TABLE (
    id BIGINT,
    type VARCHAR(20),
    category VARCHAR(100),
    description TEXT,
    amount NUMERIC,
    account_id BIGINT,
    destination_account_id BIGINT,
    savings_goal_id BIGINT,
    occurred_at DATE,
    source VARCHAR(20),
    account_name VARCHAR(100),
    destination_account_name VARCHAR(100),
    savings_goal_name VARCHAR(120)
)
LANGUAGE sql
STABLE
AS $$
    SELECT t.id_transaksi,
           t.jenis,
           t.kategori,
           t.keterangan,
           t.nominal,
           t.id_akun,
           t.id_akun_tujuan,
           t.id_tabungan,
           t.tanggal,
           t.sumber,
           a.nama,
           da.nama,
           sg.nama
    FROM transaksi t
    LEFT JOIN akun a ON a.id_akun = t.id_akun
    LEFT JOIN akun da ON da.id_akun = t.id_akun_tujuan
    LEFT JOIN tabungan sg ON sg.id_tabungan = t.id_tabungan
    WHERE t.id_pengguna = $1
      AND t.dihapus_pada IS NULL
    ORDER BY t.tanggal DESC, t.id_transaksi DESC
    LIMIT $2
$$;

-- 5. Detail satu transaksi milik pengguna.
CREATE OR REPLACE FUNCTION fn_transaksi_detail(p_user BIGINT, p_id BIGINT)
RETURNS TABLE (
    id BIGINT,
    type VARCHAR(20),
    category VARCHAR(100),
    description TEXT,
    amount NUMERIC,
    account_id BIGINT,
    destination_account_id BIGINT,
    savings_goal_id BIGINT,
    occurred_at DATE,
    source VARCHAR(20),
    account_name VARCHAR(100),
    destination_account_name VARCHAR(100),
    savings_goal_name VARCHAR(120)
)
LANGUAGE sql
STABLE
AS $$
    SELECT t.id_transaksi,
           t.jenis,
           t.kategori,
           t.keterangan,
           t.nominal,
           t.id_akun,
           t.id_akun_tujuan,
           t.id_tabungan,
           t.tanggal,
           t.sumber,
           a.nama,
           da.nama,
           sg.nama
    FROM transaksi t
    LEFT JOIN akun a ON a.id_akun = t.id_akun
    LEFT JOIN akun da ON da.id_akun = t.id_akun_tujuan
    LEFT JOIN tabungan sg ON sg.id_tabungan = t.id_tabungan
    WHERE t.id_transaksi = $2
      AND t.id_pengguna = $1
      AND t.dihapus_pada IS NULL
$$;

-- 6. Daftar hutang/piutang dengan status turunan (settled/overdue/active).
CREATE OR REPLACE FUNCTION fn_hutang_piutang_list(p_user BIGINT)
RETURNS TABLE (
    id BIGINT,
    debt_type VARCHAR(20),
    person_name VARCHAR(120),
    description TEXT,
    total_amount NUMERIC,
    remaining_amount NUMERIC,
    due_date DATE,
    status TEXT
)
LANGUAGE sql
STABLE
AS $$
    SELECT h.id_hutang_piutang,
           h.jenis_hutang,
           h.nama_orang,
           h.keterangan,
           h.total_nominal,
           h.sisa_nominal,
           h.jatuh_tempo,
           CASE
               WHEN h.status = 'settled' THEN 'settled'
               WHEN h.jatuh_tempo < CURRENT_DATE THEN 'overdue'
               ELSE 'active'
           END
    FROM hutang_piutang h
    WHERE h.id_pengguna = $1
    ORDER BY h.jatuh_tempo NULLS LAST, h.dibuat_pada DESC
$$;

-- 7. Total pemasukan bulan berjalan.
CREATE OR REPLACE FUNCTION fn_total_pemasukan_bulan_ini(p_user BIGINT)
RETURNS NUMERIC
LANGUAGE sql
STABLE
AS $$
    SELECT COALESCE(SUM(t.nominal), 0)
    FROM transaksi t
    WHERE t.id_pengguna = $1
      AND t.jenis = 'income'
      AND t.dihapus_pada IS NULL
      AND date_trunc('month', t.tanggal) = date_trunc('month', CURRENT_DATE)
$$;

-- 8. Total pengeluaran bulan berjalan.
CREATE OR REPLACE FUNCTION fn_total_pengeluaran_bulan_ini(p_user BIGINT)
RETURNS NUMERIC
LANGUAGE sql
STABLE
AS $$
    SELECT COALESCE(SUM(t.nominal), 0)
    FROM transaksi t
    WHERE t.id_pengguna = $1
      AND t.jenis = 'expense'
      AND t.dihapus_pada IS NULL
      AND date_trunc('month', t.tanggal) = date_trunc('month', CURRENT_DATE)
$$;

-- 9. Simpan/ubah batas anggaran bulanan (upsert) dan kembalikan id anggaran.
CREATE OR REPLACE FUNCTION fn_simpan_anggaran(
    p_user BIGINT,
    p_month DATE,
    p_category VARCHAR(100),
    p_amount NUMERIC
)
RETURNS BIGINT
LANGUAGE plpgsql
AS $$
DECLARE
    v_id BIGINT;
BEGIN
    INSERT INTO anggaran (id_pengguna, bulan, kategori, batas_nominal)
    VALUES (p_user, p_month, p_category, p_amount)
    ON CONFLICT (id_pengguna, bulan, kategori)
    DO UPDATE SET batas_nominal = EXCLUDED.batas_nominal,
                  diperbarui_pada = NOW()
    RETURNING id_anggaran INTO v_id;

    RETURN v_id;
END;
$$;

COMMIT;
