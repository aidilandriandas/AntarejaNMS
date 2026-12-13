-- Setiap perangkat yang IP-nya (host berupa IPv4) belum tercatat di IPAM otomatis mendapat catatan IP (source 'device').
-- Berlaku untuk semua jalur tambah perangkat: form, impor CSV, discovery, UniFi, cek layanan, collector.
-- Catatan dari Excel atau isian manual tidak pernah ditimpa. Catatan 'device' ikut nama/kategori perangkatnya,
-- pindah bila IP perangkat diganti, dan dihapus bila perangkatnya dihapus (selama tidak ada perangkat lain di IP itu).

ALTER TABLE ip_records DROP CONSTRAINT IF EXISTS ip_records_source_check;
ALTER TABLE ip_records ADD CONSTRAINT ip_records_source_check CHECK (source IN ('manual', 'excel', 'device'));

CREATE OR REPLACE FUNCTION antareja_ipam_kind(cat TEXT) RETURNS TEXT LANGUAGE sql IMMUTABLE AS $$
    SELECT CASE cat
        WHEN 'core' THEN 'router' WHEN 'firewall' THEN 'router'
        WHEN 'distribution' THEN 'switch' WHEN 'access' THEN 'switch'
        WHEN 'wireless' THEN 'ap' WHEN 'ptp' THEN 'ptp' WHEN 'server' THEN 'server'
        WHEN 'nvr' THEN 'nvr' WHEN 'cctv' THEN 'kamera' ELSE 'lain' END
$$;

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
            ON CONFLICT (ip) DO UPDATE SET name = EXCLUDED.name, kind = EXCLUDED.kind, updated_at = now()
                WHERE ip_records.source = 'device';
        EXCEPTION WHEN invalid_text_representation THEN
            NULL; -- mis. 999.1.1.1: bukan IP sah, abaikan
        END;
    END IF;
    RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS devices_ipam_sync ON devices;
CREATE TRIGGER devices_ipam_sync AFTER INSERT OR DELETE OR UPDATE OF host, name, category ON devices
    FOR EACH ROW EXECUTE FUNCTION antareja_ipam_device_sync();

-- Perangkat yang sudah ada
INSERT INTO ip_records (ip, name, kind, source, note)
SELECT DISTINCT ON (host::inet) host::inet, left(name, 128), antareja_ipam_kind(category), 'device', 'Dicatat otomatis dari daftar perangkat'
FROM devices
WHERE host ~ '^(25[0-5]|2[0-4]\d|1?\d?\d)(\.(25[0-5]|2[0-4]\d|1?\d?\d)){3}$'
ORDER BY host::inet, id
ON CONFLICT (ip) DO NOTHING;
