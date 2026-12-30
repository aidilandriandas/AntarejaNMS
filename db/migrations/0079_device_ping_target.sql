-- Target ping Global view (mis. gateway ISP) tetap perangkat ping bagi collector, tapi ditandai supaya tidak
-- bercampur di daftar Perangkat. Target lama yang dibuat dari Global view ikut ditandai.
ALTER TABLE devices ADD COLUMN IF NOT EXISTS ping_target BOOLEAN NOT NULL DEFAULT false;
UPDATE devices SET ping_target = true WHERE notes = 'Target ping Global view' AND NOT snmp_enabled;
