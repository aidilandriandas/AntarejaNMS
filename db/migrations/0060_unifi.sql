-- Integrasi UniFi Controller: ANTAREJA membaca status perangkat UniFi (AP, switch, gateway)
-- langsung dari controller, jadi perangkatnya tidak perlu SNMP. Hanya membaca, tidak mengubah apa pun di controller.
CREATE TABLE IF NOT EXISTS unifi_controllers (
    id            BIGSERIAL PRIMARY KEY,
    name          VARCHAR(100) NOT NULL,
    url           VARCHAR(255) NOT NULL,              -- mis. https://10.0.0.5:8443 atau https://udm.lokal
    site          VARCHAR(64)  NOT NULL DEFAULT 'default', -- nama site di controller (bagian URL /api/s/<site>)
    username      VARCHAR(128) NOT NULL,
    password_enc  TEXT,                                -- Crypt::encryptString, kunci ANTAREJA_APP_KEY
    verify_tls    BOOLEAN      NOT NULL DEFAULT false, -- controller umumnya memakai sertifikat buatan sendiri
    enabled       BOOLEAN      NOT NULL DEFAULT true,
    auto_add      BOOLEAN      NOT NULL DEFAULT true,  -- perangkat UniFi yang belum terdaftar ditambahkan (ping saja)
    site_id       BIGINT       REFERENCES sites(id) ON DELETE SET NULL, -- site ANTAREJA untuk perangkat yang ditambahkan otomatis
    status        VARCHAR(10)  NOT NULL DEFAULT 'unknown' CHECK (status IN ('unknown', 'ok', 'error')),
    last_error    VARCHAR(300),
    last_at       TIMESTAMPTZ,
    unifi_os      BOOLEAN,                             -- terdeteksi saat login: UniFi OS (UDM, Cloud Key Gen2) atau software biasa
    device_count  INTEGER      NOT NULL DEFAULT 0,
    created_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS unifi_devices (
    id            BIGSERIAL PRIMARY KEY,
    controller_id BIGINT       NOT NULL REFERENCES unifi_controllers(id) ON DELETE CASCADE,
    mac           VARCHAR(17)  NOT NULL,
    device_id     BIGINT       REFERENCES devices(id) ON DELETE SET NULL,
    name          VARCHAR(128),
    model         VARCHAR(64),
    type          VARCHAR(8),                          -- uap, usw, ugw, udm, uxg, ...
    ip            VARCHAR(64),
    version       VARCHAR(64),
    state         SMALLINT,                            -- 0 terputus, 1 tersambung, 4 upgrade, 5 provisioning, 6 heartbeat terlewat, ...
    adopted       BOOLEAN      NOT NULL DEFAULT true,
    disabled      BOOLEAN      NOT NULL DEFAULT false,
    uptime_s      BIGINT,
    clients       INTEGER,
    satisfaction  SMALLINT,
    temperature   REAL,
    last_seen     TIMESTAMPTZ,                         -- terakhir perangkat melapor ke controller
    state_since   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at    TIMESTAMPTZ  NOT NULL DEFAULT now(),
    UNIQUE (controller_id, mac)
);
CREATE INDEX IF NOT EXISTS unifi_devices_device_idx ON unifi_devices (device_id);
