-- Tombol ke web lain di halaman Dashboard (aplikasi internal tim atau web luar).
CREATE TABLE IF NOT EXISTS web_links (
    id          BIGSERIAL PRIMARY KEY,
    name        VARCHAR(80)  NOT NULL,
    url         VARCHAR(500) NOT NULL,
    description VARCHAR(200),
    color       VARCHAR(12)  NOT NULL DEFAULT 'blue',
    sort        INTEGER      NOT NULL DEFAULT 0,
    new_tab     BOOLEAN      NOT NULL DEFAULT TRUE,
    created_by  BIGINT REFERENCES users(id) ON DELETE SET NULL,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS web_links_sort ON web_links (sort, name);
