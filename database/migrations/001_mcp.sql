-- Migrasi idempoten: menambahkan tabel autentikasi & sesi MCP.
-- Jalankan: php bin/migrate-mcp.php
-- Aman diulang (CREATE TABLE IF NOT EXISTS).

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

CREATE TABLE IF NOT EXISTS mcp_sessions (
    session_hash VARCHAR(64) PRIMARY KEY,
    id_pengguna BIGINT NOT NULL REFERENCES pengguna(id_pengguna) ON DELETE CASCADE,
    client_id TEXT,
    scopes TEXT NOT NULL,
    principal VARCHAR(200) NOT NULL,
    expires_at TIMESTAMPTZ NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS idx_mcp_sessions_expiry ON mcp_sessions(expires_at);
