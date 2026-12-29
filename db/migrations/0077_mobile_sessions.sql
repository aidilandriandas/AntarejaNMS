-- Login aplikasi Android ANTAREJA. Token disimpan sebagai hash SHA-256; satu baris per HP.
CREATE TABLE IF NOT EXISTS mobile_sessions (
    id            BIGSERIAL PRIMARY KEY,
    user_id       BIGINT       NOT NULL REFERENCES users(id) ON DELETE CASCADE,
    token_hash    CHAR(64)     NOT NULL UNIQUE,
    device_name   VARCHAR(128) NOT NULL DEFAULT '',
    app_version   VARCHAR(32),
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    last_seen_at  TIMESTAMPTZ,
    last_ip       VARCHAR(64),
    revoked_at    TIMESTAMPTZ
);
CREATE INDEX IF NOT EXISTS mobile_sessions_user_idx ON mobile_sessions (user_id);
-- APK yang diunggah admin supaya HP bisa mengunduh dari server ANTAREJA sendiri (satu baris, versi terbaru)
CREATE TABLE IF NOT EXISTS mobile_apk (
    id           SMALLINT     PRIMARY KEY DEFAULT 1 CHECK (id = 1),
    version      VARCHAR(32)  NOT NULL,
    size         INTEGER      NOT NULL,
    sha256       CHAR(64)     NOT NULL,
    data         BYTEA        NOT NULL,
    uploaded_by  BIGINT       REFERENCES users(id) ON DELETE SET NULL,
    uploaded_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
