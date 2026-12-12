-- IPAM mengikuti cara engineer mencatat di Excel: subnet per VLAN dengan gateway, range peruntukan di dalam subnet,
-- catatan IP per perangkat (nama, jenis, MAC, model, lokasi), dan aturan host standar. Bisa diisi dari web atau impor Excel.
-- Kolom user/password di Excel tidak pernah dibaca atau disimpan.

ALTER TABLE subnets ADD COLUMN IF NOT EXISTS gateway   INET;
ALTER TABLE subnets ADD COLUMN IF NOT EXISTS vlan_name VARCHAR(64);
ALTER TABLE subnets ADD COLUMN IF NOT EXISTS iface     VARCHAR(32);   -- mis. "Vlan", "Bridge Trunk"

-- Range peruntukan di dalam subnet, mis. 10.24.5.2 sampai 10.24.5.254 untuk "PC SH"
CREATE TABLE IF NOT EXISTS ip_ranges (
    id          BIGSERIAL PRIMARY KEY,
    subnet_id   BIGINT       NOT NULL REFERENCES subnets(id) ON DELETE CASCADE,
    start_ip    INET         NOT NULL,
    end_ip      INET         NOT NULL,
    purpose     VARCHAR(64)  NOT NULL,
    note        VARCHAR(255),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    CHECK (start_ip <= end_ip)
);
CREATE INDEX IF NOT EXISTS ip_ranges_subnet_idx ON ip_ranges (subnet_id, start_ip);

-- Catatan IP: satu IP satu catatan. source 'excel' = dari impor (bisa diganti impor berikutnya), 'manual' = diisi di web.
CREATE TABLE IF NOT EXISTS ip_records (
    id          BIGSERIAL PRIMARY KEY,
    ip          INET         NOT NULL UNIQUE,
    name        VARCHAR(128),
    kind        VARCHAR(24)  NOT NULL DEFAULT 'lain',
    mac         VARCHAR(17),
    model       VARCHAR(64),
    location    VARCHAR(128),
    note        VARCHAR(255),
    source      VARCHAR(8)   NOT NULL DEFAULT 'manual' CHECK (source IN ('manual', 'excel')),
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS ip_records_mac_idx ON ip_records (mac);
