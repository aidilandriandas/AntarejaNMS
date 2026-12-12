-- Cek layanan tidak lagi memilih perangkat di form. Alamat cek TCP/DNS disimpan di cek itu sendiri (host),
-- perangkatnya dicari otomatis dari alamat yang dicek. device_id tetap wajib: problem, maintenance, dan notifikasi
-- cek menumpang ke perangkat itu.
ALTER TABLE service_checks ADD COLUMN IF NOT EXISTS host VARCHAR(255);

-- Cek manual yang sudah ada: isi host dari perangkatnya supaya tetap memeriksa alamat yang sama.
UPDATE service_checks c SET host = d.host FROM devices d
 WHERE d.id = c.device_id AND c.type IN ('tcp', 'dns') AND c.host IS NULL AND c.template_check_id IS NULL;

-- Cek HTTP manual yang perangkatnya tidak cocok dengan alamat URL: pindahkan ke perangkat yang host-nya sama
-- dengan host di URL, bila perangkat itu ada.
UPDATE service_checks c SET device_id = m.id FROM (
    SELECT c2.id AS check_id, min(d.id) AS id
      FROM service_checks c2
      JOIN devices d ON lower(d.host) = lower(substring(c2.url FROM '^[A-Za-z]+://\[?([^/:\]]+)'))
     WHERE c2.type = 'http' AND c2.template_check_id IS NULL
     GROUP BY c2.id
) m
 WHERE m.check_id = c.id AND c.device_id <> m.id;
