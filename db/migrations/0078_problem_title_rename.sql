-- Judul problem ikut nama perangkat. Collector menulis ulang judul problem aktif tiap siklus; trigger ini membuatnya
-- langsung berubah saat nama disimpan (dari web, impor, ubah massal atau collector), termasuk riwayat yang sudah selesai.
-- Hanya awalan judul yang sama persis dengan nama lama yang diganti (mis. "Radio Pit A down", "Radio Pit A: port 3 putus").
CREATE OR REPLACE FUNCTION antareja_problem_title_rename() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF NEW.name IS DISTINCT FROM OLD.name AND OLD.name IS NOT NULL AND OLD.name <> '' AND NEW.name IS NOT NULL THEN
        UPDATE problems
           SET title = NEW.name || substr(title, length(OLD.name) + 1)
         WHERE device_id = NEW.id
           AND left(title, length(OLD.name)) = OLD.name;
    END IF;
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS devices_problem_title_rename ON devices;
CREATE TRIGGER devices_problem_title_rename AFTER UPDATE OF name ON devices
    FOR EACH ROW EXECUTE FUNCTION antareja_problem_title_rename();
