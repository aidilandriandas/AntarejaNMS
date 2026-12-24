-- Problem tambahan ala Zabbix:
--  1. Kesehatan site UniFi (subsystem WAN, LAN, WLAN, WWW, VPN dari stat/health) dan firmware yang bisa di-update.
--  2. Kecepatan port turun dibanding kecepatan tertinggi yang pernah terbaca (mis. 10G jadi 1G).
ALTER TABLE unifi_controllers ADD COLUMN IF NOT EXISTS health    JSONB;        -- [{"subsystem":"wan","status":"ok"}, ...]; NULL bila belum/gagal terbaca
ALTER TABLE unifi_controllers ADD COLUMN IF NOT EXISTS health_at TIMESTAMPTZ;
-- Perangkat ANTAREJA tempat problem kesehatan site dicatat. Kosong: dicari otomatis (host = alamat controller,
-- lalu gateway UniFi di controller itu).
ALTER TABLE unifi_controllers ADD COLUMN IF NOT EXISTS device_id BIGINT REFERENCES devices(id) ON DELETE SET NULL;

ALTER TABLE unifi_devices ADD COLUMN IF NOT EXISTS upgradable BOOLEAN NOT NULL DEFAULT false;
ALTER TABLE unifi_devices ADD COLUMN IF NOT EXISTS upgrade_to VARCHAR(64);

-- Kecepatan tertinggi yang pernah terbaca per port (bit/detik), hanya saat port up. Ikut terhapus bila port hilang dari perangkat.
ALTER TABLE interfaces ADD COLUMN IF NOT EXISTS speed_max BIGINT;

