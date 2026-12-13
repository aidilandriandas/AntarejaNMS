-- Kamera di NVR: ANTAREJA membaca daftar kamera (channel IP) dari NVR Hikvision lewat ISAPI
-- (GET /ISAPI/ContentMgmt/InputProxy/channels dan .../channels/status, HTTP Digest). Hanya baca.
-- Login NVR memakai profil login kamera (user & password terenkripsi), jadi tidak ada password baru di sini.

CREATE TABLE IF NOT EXISTS nvr_sources (
    device_id     BIGINT PRIMARY KEY REFERENCES devices(id) ON DELETE CASCADE,   -- perangkat NVR
    profile_id    BIGINT REFERENCES camera_profiles(id) ON DELETE SET NULL,      -- login NVR
    http_port     INTEGER     NOT NULL DEFAULT 80 CHECK (http_port BETWEEN 1 AND 65535),
    https         BOOLEAN     NOT NULL DEFAULT FALSE,
    enabled       BOOLEAN     NOT NULL DEFAULT TRUE,
    auto_add      BOOLEAN     NOT NULL DEFAULT TRUE,   -- kamera yang IP-nya belum terdaftar jadi perangkat baru
    add_cctv      BOOLEAN     NOT NULL DEFAULT TRUE,   -- kamera ikut masuk CCTV (live view lewat channel NVR)
    status        VARCHAR(8)  NOT NULL DEFAULT 'unknown' CHECK (status IN ('unknown', 'ok', 'error')),
    last_error    TEXT,
    last_at       TIMESTAMPTZ,
    channel_count INTEGER     NOT NULL DEFAULT 0,
    created_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS nvr_channels (
    id            BIGSERIAL PRIMARY KEY,
    nvr_device_id BIGINT      NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    channel       INTEGER     NOT NULL,
    name          VARCHAR(128),
    ip            VARCHAR(64),
    protocol      VARCHAR(32),
    model         VARCHAR(64),
    online        BOOLEAN,                -- NULL bila NVR tidak memberi status
    device_id     BIGINT REFERENCES devices(id) ON DELETE SET NULL,   -- perangkat kamera di ANTAREJA
    camera_id     BIGINT REFERENCES cameras(id) ON DELETE SET NULL,   -- entri CCTV
    state_since   TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (nvr_device_id, channel)
);
CREATE INDEX IF NOT EXISTS nvr_channels_device_idx ON nvr_channels (device_id);
