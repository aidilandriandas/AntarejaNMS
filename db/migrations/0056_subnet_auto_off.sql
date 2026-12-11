-- Subnet tidak lagi dibuat otomatis dari IP interface perangkat: link PTP /30 dan IP manajemen membuat daftar penuh
-- subnet yang tidak berguna. Subnet otomatis yang belum pernah diisi (nama, site, VLAN, catatan kosong) dihapus;
-- yang sudah diberi keterangan dianggap dipakai dan diubah jadi manual.
DELETE FROM subnets WHERE source = 'auto' AND name IS NULL AND site_id IS NULL AND vlan IS NULL AND (note IS NULL OR note = '');
UPDATE subnets SET source = 'manual' WHERE source = 'auto';
