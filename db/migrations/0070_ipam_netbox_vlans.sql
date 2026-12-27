-- IPAM bertingkat: status dan peran subnet, status catatan IP, serta daftar VLAN terdaftar (grup per site).
-- Hierarki subnet tidak disimpan: induk dihitung dari CIDR (subnet terkecil yang memuatnya).

ALTER TABLE subnets ADD COLUMN IF NOT EXISTS status VARCHAR(12) NOT NULL DEFAULT 'active';
ALTER TABLE subnets ADD COLUMN IF NOT EXISTS role   VARCHAR(32);
DO $$ BEGIN
    ALTER TABLE subnets ADD CONSTRAINT subnets_status_chk CHECK (status IN ('active', 'container', 'reserved', 'deprecated'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

ALTER TABLE ip_records ADD COLUMN IF NOT EXISTS status VARCHAR(12) NOT NULL DEFAULT 'active';
DO $$ BEGIN
    ALTER TABLE ip_records ADD CONSTRAINT ip_records_status_chk CHECK (status IN ('active', 'reserved', 'dhcp', 'deprecated'));
EXCEPTION WHEN duplicate_object THEN NULL; END $$;

CREATE TABLE IF NOT EXISTS vlan_groups (
    id          BIGSERIAL PRIMARY KEY,
    name        VARCHAR(64)  NOT NULL UNIQUE,
    site_id     BIGINT REFERENCES sites(id) ON DELETE SET NULL,
    note        VARCHAR(255),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TABLE IF NOT EXISTS vlans (
    id          BIGSERIAL PRIMARY KEY,
    group_id    BIGINT REFERENCES vlan_groups(id) ON DELETE CASCADE,
    vid         INTEGER      NOT NULL CHECK (vid BETWEEN 1 AND 4094),
    name        VARCHAR(64)  NOT NULL,
    status      VARCHAR(12)  NOT NULL DEFAULT 'active' CHECK (status IN ('active', 'reserved', 'deprecated')),
    role        VARCHAR(32),
    note        VARCHAR(255),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
-- satu nomor VLAN sekali per grup; VLAN tanpa grup berlaku global
CREATE UNIQUE INDEX IF NOT EXISTS vlans_group_vid_uq ON vlans (COALESCE(group_id, 0), vid);

ALTER TABLE subnets ADD COLUMN IF NOT EXISTS vlan_id BIGINT REFERENCES vlans(id) ON DELETE SET NULL;
