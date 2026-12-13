-- Info operasional untuk layar Command Center: jadwal blasting, cuaca, kondisi jalan, K3, informasi umum.
-- Diisi operator. Tampil di layar selama berlaku (starts_at sampai ends_at) dan 24 jam sebelum mulai.
CREATE TABLE IF NOT EXISTS cc_notices (
    id          BIGSERIAL PRIMARY KEY,
    kind        VARCHAR(16)  NOT NULL DEFAULT 'info' CHECK (kind IN ('blasting', 'cuaca', 'jalan', 'k3', 'info')),
    level       VARCHAR(8)   NOT NULL DEFAULT 'info' CHECK (level IN ('info', 'warn', 'crit')),
    title       VARCHAR(160) NOT NULL,
    detail      TEXT,
    site_id     BIGINT REFERENCES sites(id) ON DELETE SET NULL,
    starts_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    ends_at     TIMESTAMPTZ,
    created_by  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK (ends_at IS NULL OR ends_at > starts_at)
);
CREATE INDEX IF NOT EXISTS cc_notices_window ON cc_notices (starts_at, ends_at);
