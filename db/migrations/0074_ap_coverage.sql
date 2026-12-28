-- Area coverage AP di peta lokasi: radius perkiraan (meter), arah antena (0 = utara, searah jarum jam) dan lebar
-- sudut untuk antena sektor. Kosong = omni. map_plans.width_m: lebar denah sebenarnya supaya radius bisa digambar di denah.
ALTER TABLE devices ADD COLUMN IF NOT EXISTS coverage_m       INTEGER;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS coverage_azimuth SMALLINT;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS coverage_beam    SMALLINT;
ALTER TABLE map_plans ADD COLUMN IF NOT EXISTS width_m REAL;
DO $$ BEGIN
    ALTER TABLE devices ADD CONSTRAINT devices_coverage_chk CHECK ((coverage_m IS NULL OR coverage_m BETWEEN 1 AND 50000)
        AND (coverage_azimuth IS NULL OR coverage_azimuth BETWEEN 0 AND 359) AND (coverage_beam IS NULL OR coverage_beam BETWEEN 10 AND 360));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
DO $$ BEGIN
    ALTER TABLE map_plans ADD CONSTRAINT map_plans_width_m_chk CHECK (width_m IS NULL OR width_m > 0);
EXCEPTION WHEN duplicate_object THEN NULL; END $$;
