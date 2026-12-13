-- Migrasi integritas & keamanan (idempoten).

-- Rate limiter untuk login/OTP/OAuth.
CREATE TABLE IF NOT EXISTS auth_rate_limits (
    cache_key VARCHAR(64) PRIMARY KEY,
    attempts INTEGER NOT NULL DEFAULT 0,
    window_start TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_auth_rate_limits_window ON auth_rate_limits(window_start);

-- Penanda transaksi pembayaran hutang/piutang agar tidak bisa dihapus langsung.
ALTER TABLE transaksi ADD COLUMN IF NOT EXISTS id_hutang_piutang BIGINT;
CREATE INDEX IF NOT EXISTS idx_transaksi_hutang ON transaksi(id_hutang_piutang) WHERE id_hutang_piutang IS NOT NULL;

-- Principal sesi MCP dapat berupa URL CIMD yang panjang.
ALTER TABLE mcp_sessions ALTER COLUMN principal TYPE TEXT;

DO $cashflash$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'akun_saldo_ge_terkunci') THEN
        ALTER TABLE akun ADD CONSTRAINT akun_saldo_ge_terkunci CHECK (saldo >= saldo_terkunci);
    END IF;
END
$cashflash$;

DO $cashflash$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'hutang_sisa_le_total') THEN
        ALTER TABLE hutang_piutang ADD CONSTRAINT hutang_sisa_le_total CHECK (sisa_nominal <= total_nominal);
    END IF;
END
$cashflash$;
