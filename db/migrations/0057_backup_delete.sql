-- Hapus backup dari web: web menandai baris 'delete', layanan backup (satu-satunya yang boleh menulis folder backup)
-- menghapus berkasnya lalu menandai 'deleted'.
ALTER TABLE backups DROP CONSTRAINT IF EXISTS backups_status_check;
ALTER TABLE backups ADD CONSTRAINT backups_status_check CHECK (status IN ('requested', 'running', 'ok', 'failed', 'delete', 'deleted'));
