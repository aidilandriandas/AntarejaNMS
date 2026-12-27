-- Rak per site, posisi perangkat di rak (unit U), item pasif yang tidak dipantau (patch panel, PDU, rak kabel),
-- dan kabel port ke port. Ujung kabel adalah perangkat ATAU item rak; jalur dilacak lewat patch panel
-- (port patch panel yang sama punya kabel depan dan belakang).

CREATE TABLE IF NOT EXISTS racks (
    id          BIGSERIAL PRIMARY KEY,
    site_id     BIGINT REFERENCES sites(id) ON DELETE SET NULL,
    name        VARCHAR(64)  NOT NULL,
    location    VARCHAR(128),
    u_height    SMALLINT     NOT NULL DEFAULT 42 CHECK (u_height BETWEEN 1 AND 60),
    note        VARCHAR(255),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS racks_site_name_uq ON racks (COALESCE(site_id, 0), lower(name));

CREATE TABLE IF NOT EXISTS rack_items (
    id          BIGSERIAL PRIMARY KEY,
    rack_id     BIGINT       NOT NULL REFERENCES racks(id) ON DELETE CASCADE,
    name        VARCHAR(64)  NOT NULL,
    kind        VARCHAR(12)  NOT NULL DEFAULT 'patch' CHECK (kind IN ('patch', 'pdu', 'ups', 'shelf', 'cablemgmt', 'other')),
    u           SMALLINT,
    height      SMALLINT     NOT NULL DEFAULT 1 CHECK (height BETWEEN 1 AND 20),
    face        VARCHAR(5)   NOT NULL DEFAULT 'front' CHECK (face IN ('front', 'rear')),
    ports       SMALLINT     CHECK (ports BETWEEN 1 AND 288),
    note        VARCHAR(255),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS rack_items_rack_idx ON rack_items (rack_id);

ALTER TABLE devices ADD COLUMN IF NOT EXISTS rack_id     BIGINT REFERENCES racks(id) ON DELETE SET NULL;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS rack_u      SMALLINT;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS rack_height SMALLINT NOT NULL DEFAULT 1;
ALTER TABLE devices ADD COLUMN IF NOT EXISTS rack_face   VARCHAR(5) NOT NULL DEFAULT 'front';

CREATE TABLE IF NOT EXISTS cables (
    id           BIGSERIAL PRIMARY KEY,
    label        VARCHAR(32),
    a_device_id  BIGINT REFERENCES devices(id) ON DELETE CASCADE,
    a_item_id    BIGINT REFERENCES rack_items(id) ON DELETE CASCADE,
    a_port       VARCHAR(64)  NOT NULL,
    b_device_id  BIGINT REFERENCES devices(id) ON DELETE CASCADE,
    b_item_id    BIGINT REFERENCES rack_items(id) ON DELETE CASCADE,
    b_port       VARCHAR(64)  NOT NULL,
    type         VARCHAR(12)  NOT NULL DEFAULT 'cat6' CHECK (type IN ('cat5e', 'cat6', 'cat6a', 'fo_sm', 'fo_mm', 'dac', 'coax', 'power', 'other')),
    color        VARCHAR(24),
    length_m     NUMERIC(8, 1) CHECK (length_m > 0),
    status       VARCHAR(12)  NOT NULL DEFAULT 'connected' CHECK (status IN ('connected', 'planned', 'retired')),
    note         VARCHAR(255),
    created_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK ((a_device_id IS NULL) <> (a_item_id IS NULL)),
    CHECK ((b_device_id IS NULL) <> (b_item_id IS NULL))
);
CREATE INDEX IF NOT EXISTS cables_a_dev_idx  ON cables (a_device_id, a_port);
CREATE INDEX IF NOT EXISTS cables_b_dev_idx  ON cables (b_device_id, b_port);
CREATE INDEX IF NOT EXISTS cables_a_item_idx ON cables (a_item_id, a_port);
CREATE INDEX IF NOT EXISTS cables_b_item_idx ON cables (b_item_id, b_port);
