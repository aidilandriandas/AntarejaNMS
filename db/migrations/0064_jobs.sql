-- Job: daftar pekerjaan tim (pending, dikerjakan, menunggu, selesai) supaya bisa dilacak dan tidak terlupa.
-- Setiap perubahan status dan catatan progres disimpan di job_notes sebagai riwayat.

CREATE TABLE IF NOT EXISTS jobs (
    id           BIGSERIAL PRIMARY KEY,
    title        VARCHAR(160) NOT NULL,
    description  TEXT,
    status       VARCHAR(12)  NOT NULL DEFAULT 'pending'
                 CHECK (status IN ('pending', 'progress', 'waiting', 'done', 'cancelled')),
    priority     VARCHAR(8)   NOT NULL DEFAULT 'normal' CHECK (priority IN ('low', 'normal', 'high', 'urgent')),
    progress     SMALLINT     NOT NULL DEFAULT 0 CHECK (progress BETWEEN 0 AND 100),
    waiting_for  VARCHAR(160),                 -- menunggu apa: barang, vendor, persetujuan, jadwal
    assignee_id  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    site_id      BIGINT REFERENCES sites(id) ON DELETE SET NULL,
    device_id    BIGINT REFERENCES devices(id) ON DELETE SET NULL,
    due_date     DATE,
    started_at   TIMESTAMPTZ,
    done_at      TIMESTAMPTZ,
    created_by   BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at   TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS jobs_status_idx ON jobs (status, due_date);
CREATE INDEX IF NOT EXISTS jobs_assignee_idx ON jobs (assignee_id);

CREATE TABLE IF NOT EXISTS job_notes (
    id         BIGSERIAL PRIMARY KEY,
    job_id     BIGINT      NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
    user_id    BIGINT      REFERENCES users(id) ON DELETE SET NULL,
    kind       VARCHAR(8)  NOT NULL DEFAULT 'note' CHECK (kind IN ('note', 'status')),
    body       TEXT        NOT NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS job_notes_job_idx ON job_notes (job_id, created_at DESC);
