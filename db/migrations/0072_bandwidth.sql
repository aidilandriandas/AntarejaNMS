-- Manajemen bandwidth: simple queue yang terbaca dari router MikroTik (hanya baca, lewat mapping IP otomatis)
-- dan paket batas yang dirancang engineer di ANTAREJA. Paket batas hanya menghasilkan skrip untuk disalin;
-- ANTAREJA tidak pernah mengirim konfigurasi ke router.

CREATE TABLE IF NOT EXISTS router_queues (
    reporter_id BIGINT       NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    pos         INTEGER      NOT NULL,
    name        VARCHAR(128) NOT NULL,
    target      VARCHAR(1000) NOT NULL,
    parent      VARCHAR(128),
    queue_kind  VARCHAR(128),
    max_up      BIGINT       NOT NULL DEFAULT 0,
    max_down    BIGINT       NOT NULL DEFAULT 0,
    limit_up    BIGINT       NOT NULL DEFAULT 0,
    limit_down  BIGINT       NOT NULL DEFAULT 0,
    disabled    BOOLEAN      NOT NULL DEFAULT FALSE,
    dynamic     BOOLEAN      NOT NULL DEFAULT FALSE,
    comment     VARCHAR(255),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    PRIMARY KEY (reporter_id, pos)
);

CREATE TABLE IF NOT EXISTS bw_policies (
    id            BIGSERIAL PRIMARY KEY,
    name          VARCHAR(64)  NOT NULL UNIQUE,
    router_id     BIGINT REFERENCES devices(id) ON DELETE SET NULL,
    subnet_id     BIGINT REFERENCES subnets(id) ON DELETE CASCADE,
    target        VARCHAR(255) NOT NULL,                 -- CIDR atau IP, bisa lebih dari satu dipisah koma
    mode          VARCHAR(8)   NOT NULL DEFAULT 'pcq' CHECK (mode IN ('pcq', 'shared')),
    total_down    INTEGER      NOT NULL DEFAULT 0 CHECK (total_down >= 0),   -- kbps, 0 = tanpa batas total
    total_up      INTEGER      NOT NULL DEFAULT 0 CHECK (total_up >= 0),
    user_down     INTEGER      NOT NULL DEFAULT 0 CHECK (user_down >= 0),    -- kbps per IP (mode pcq)
    user_up       INTEGER      NOT NULL DEFAULT 0 CHECK (user_up >= 0),
    note          VARCHAR(255),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);
