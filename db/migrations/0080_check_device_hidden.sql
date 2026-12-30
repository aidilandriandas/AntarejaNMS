-- Perangkat yang dibuat otomatis untuk Cek layanan (alamat yang dicek belum terdaftar) juga tidak dicampur ke daftar
-- Perangkat. Yang ditandai: tanpa SNMP, namanya sama dengan alamatnya, dan dipakai oleh cek layanan.
UPDATE devices d SET ping_target = true
 WHERE NOT d.snmp_enabled AND lower(d.name) = lower(d.host)
   AND EXISTS (SELECT 1 FROM service_checks c WHERE c.device_id = d.id);
