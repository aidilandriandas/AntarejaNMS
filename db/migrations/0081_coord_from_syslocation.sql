-- Titik koordinat otomatis dari sysLocation SNMP (OID standar 1.3.6.1.2.1.1.6.0, isian Location di pengaturan SNMP
-- perangkat), bila isinya memuat "lintang, bujur" desimal (mis. "-2.123456, 115.123456" atau "Pit A -2.1234 115.5678").
-- Hanya mengisi perangkat yang belum punya titik; titik yang diisi atau digeser manual tidak pernah ditimpa.
CREATE OR REPLACE FUNCTION antareja_coord_from_text(t TEXT) RETURNS DOUBLE PRECISION[] LANGUAGE plpgsql IMMUTABLE AS $$
DECLARE m TEXT[]; la DOUBLE PRECISION; lo DOUBLE PRECISION;
BEGIN
    IF t IS NULL THEN RETURN NULL; END IF;
    m := regexp_match(t, '(?:^|[^0-9.])(-?[0-9]{1,2}\.[0-9]{4,})\s*[,; ]\s*(-?[0-9]{1,3}\.[0-9]{4,})(?:[^0-9.]|$)');
    IF m IS NULL THEN RETURN NULL; END IF;
    la := m[1]::DOUBLE PRECISION; lo := m[2]::DOUBLE PRECISION;
    IF abs(la) > 90 OR abs(lo) > 180 OR (la = 0 AND lo = 0) THEN RETURN NULL; END IF;
    RETURN ARRAY[round(la::numeric, 6)::DOUBLE PRECISION, round(lo::numeric, 6)::DOUBLE PRECISION];
END;
$$;

CREATE OR REPLACE FUNCTION antareja_coord_from_syslocation() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE c DOUBLE PRECISION[];
BEGIN
    IF NEW.lat IS NULL AND NEW.lng IS NULL AND NEW.sys_location IS DISTINCT FROM OLD.sys_location THEN
        c := antareja_coord_from_text(NEW.sys_location);
        IF c IS NOT NULL THEN NEW.lat := c[1]; NEW.lng := c[2]; END IF;
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS devices_coord_from_syslocation ON devices;
CREATE TRIGGER devices_coord_from_syslocation BEFORE UPDATE OF sys_location ON devices
    FOR EACH ROW EXECUTE FUNCTION antareja_coord_from_syslocation();

UPDATE devices SET lat = (antareja_coord_from_text(sys_location))[1], lng = (antareja_coord_from_text(sys_location))[2]
 WHERE lat IS NULL AND lng IS NULL AND antareja_coord_from_text(sys_location) IS NOT NULL;
