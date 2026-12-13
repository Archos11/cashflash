-- Migrasi alur tabungan langsung ke saldo akun dan dukungan transaksi pembelian tabungan (idempoten).

-- 1. Sinkronkan akun lama yang masih memakai saldo_terkunci ke saldo utama langsung.
UPDATE akun
SET saldo = saldo - saldo_terkunci,
    saldo_terkunci = 0,
    diperbarui_pada = NOW()
WHERE saldo_terkunci > 0;

-- 2. Izinkan id_akun bernilai NULL khusus untuk pembelian langsung dari saldo tabungan ('purchase').
ALTER TABLE transaksi ALTER COLUMN id_akun DROP NOT NULL;

-- 3. Perbarui CHECK constraint jenis transaksi agar mendukung 'purchase' dan pastikan id_akun tetap wajib untuk jenis lain.
DO $cashflash$
DECLARE
    r RECORD;
BEGIN
    FOR r IN
        SELECT conname
        FROM pg_constraint
        WHERE conrelid = 'transaksi'::regclass
          AND contype = 'c'
          AND pg_get_constraintdef(oid) ILIKE '%opening%'
    LOOP
        EXECUTE format('ALTER TABLE transaksi DROP CONSTRAINT IF EXISTS %I', r.conname);
    END LOOP;

    ALTER TABLE transaksi
        ADD CONSTRAINT transaksi_jenis_check
        CHECK (jenis IN ('income', 'expense', 'transfer', 'opening', 'lock', 'unlock', 'purchase'));

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'transaksi_akun_required_chk') THEN
        ALTER TABLE transaksi
            ADD CONSTRAINT transaksi_akun_required_chk
            CHECK (jenis = 'purchase' OR id_akun IS NOT NULL);
    END IF;
END
$cashflash$;
