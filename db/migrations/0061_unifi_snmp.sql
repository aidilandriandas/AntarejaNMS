-- Community SNMP v2c (terenkripsi) yang dipasang ke perangkat UniFi saat ditambahkan otomatis ke ANTAREJA.
-- Kosong = perangkat baru hanya dipantau lewat ping, seperti sebelumnya.
ALTER TABLE unifi_controllers ADD COLUMN IF NOT EXISTS snmp_community_enc TEXT;
