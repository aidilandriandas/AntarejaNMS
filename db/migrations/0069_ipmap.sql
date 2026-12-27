-- Mapping IP otomatis: lease DHCP dan tabel ARP (beserta nama host dan komentar) dibaca langsung dari router.
-- MikroTik: lewat login SSH yang sama dengan backup konfigurasi, hanya perintah print. FortiGate: token REST API
-- (profil admin baca saja), sertifikat HTTPS dicatat saat pertama terhubung lalu harus tetap sama.
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_enabled   BOOLEAN      NOT NULL DEFAULT false;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_kind      VARCHAR(16);           -- mikrotik | fortigate
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_token_enc TEXT;                  -- token REST FortiGate (terenkripsi)
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_tls_fp    VARCHAR(100);          -- sidik sertifikat HTTPS FortiGate
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_port      INTEGER;               -- port HTTPS FortiGate (bawaan 443)
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_at        TIMESTAMPTZ;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_ok        BOOLEAN;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_error     VARCHAR(255);
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_count     INTEGER;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ipmap_requested BOOLEAN      NOT NULL DEFAULT false;

CREATE TABLE IF NOT EXISTS ip_seen (
    reporter_id BIGINT       NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    ip          INET         NOT NULL,
    kind        VARCHAR(8)   NOT NULL CHECK (kind IN ('dhcp', 'arp')),
    mac         VARCHAR(17),
    hostname    VARCHAR(128),
    comment     VARCHAR(255),
    iface       VARCHAR(64),
    static      BOOLEAN      NOT NULL DEFAULT false,   -- lease statis / ARP statis
    status      VARCHAR(32),                           -- bound, waiting, dll.
    first_seen  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    last_seen   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    PRIMARY KEY (reporter_id, ip, kind)
);
CREATE INDEX IF NOT EXISTS ip_seen_ip_idx ON ip_seen (ip);

-- Daftar IP boleh diisi otomatis dari hasil baca ('auto'); catatan manual dan dari Excel tidak pernah ditimpa.
ALTER TABLE ip_records DROP CONSTRAINT IF EXISTS ip_records_source_check;
ALTER TABLE ip_records ADD CONSTRAINT ip_records_source_check CHECK (source IN ('manual', 'excel', 'device', 'auto'));

-- Perangkat yang dibuat dari hasil baca mengambil alih catatan 'auto' di IP-nya.
CREATE OR REPLACE FUNCTION antareja_ipam_device_sync() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    -- Lepas catatan 'device' dari IP lama bila perangkat dihapus atau IP-nya diganti
    IF TG_OP IN ('UPDATE', 'DELETE') AND OLD.host ~ '^\d{1,3}(\.\d{1,3}){3}$'
       AND (TG_OP = 'DELETE' OR NEW.host IS DISTINCT FROM OLD.host) THEN
        DELETE FROM ip_records r WHERE r.source = 'device' AND r.ip = OLD.host::inet
            AND NOT EXISTS (SELECT 1 FROM devices d WHERE d.host = OLD.host AND d.id <> OLD.id);
    END IF;
    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    IF NEW.host ~ '^\d{1,3}(\.\d{1,3}){3}$' THEN
        BEGIN
            INSERT INTO ip_records (ip, name, kind, source, note)
                VALUES (NEW.host::inet, left(NEW.name, 128), antareja_ipam_kind(NEW.category), 'device', 'Dicatat otomatis dari daftar perangkat')
            ON CONFLICT (ip) DO UPDATE SET name = EXCLUDED.name, kind = EXCLUDED.kind, source = 'device', note = EXCLUDED.note, updated_at = now()
                WHERE ip_records.source IN ('device', 'auto');
        EXCEPTION WHEN invalid_text_representation THEN
            NULL; -- mis. 999.1.1.1: bukan IP sah, abaikan
        END;
    END IF;
    RETURN NEW;
END $$;

