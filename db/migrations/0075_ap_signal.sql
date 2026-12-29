-- Radius coverage otomatis dari sinyal klien UniFi. Tiap pembacaan menyimpan, per AP, sinyal klien yang lemah
-- (persentil 10, supaya satu klien aneh tidak menentukan) dan median. Disimpan 7 hari.
CREATE TABLE IF NOT EXISTS unifi_ap_signal (
    controller_id BIGINT      NOT NULL REFERENCES unifi_controllers(id) ON DELETE CASCADE,
    ap_mac        VARCHAR(17) NOT NULL,
    at            TIMESTAMPTZ NOT NULL,
    clients       INTEGER     NOT NULL,
    weak_dbm      SMALLINT    NOT NULL,
    median_dbm    SMALLINT    NOT NULL,
    PRIMARY KEY (controller_id, ap_mac, at)
);
CREATE INDEX IF NOT EXISTS unifi_ap_signal_at_idx ON unifi_ap_signal (at);
-- Lingkungan AP untuk rumus redaman: indoor (dalam gedung) atau outdoor (area terbuka, pit, jalan hauling)
ALTER TABLE devices ADD COLUMN IF NOT EXISTS coverage_env VARCHAR(8);
DO $$ BEGIN
    ALTER TABLE devices ADD CONSTRAINT devices_coverage_env_chk CHECK (coverage_env IS NULL OR coverage_env IN ('indoor', 'outdoor'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
