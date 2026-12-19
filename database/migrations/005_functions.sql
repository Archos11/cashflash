-- Migrasi fungsi query PostgreSQL CashFlash (idempoten).
-- Semua fungsi memakai CREATE OR REPLACE sehingga aman dijalankan ulang.
-- Jalankan: php bin/migrate-mcp.php
-- Atau langsung di database existing: psql -f database/migrations/005_functions.sql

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
