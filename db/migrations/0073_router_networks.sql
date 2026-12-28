-- Subnet yang terpasang di interface router (MikroTik /ip address, FortiGate system interface), dibaca bersama
-- Mapping IP otomatis. Dipakai IPAM untuk menawarkan subnet yang belum dicatat.
CREATE TABLE IF NOT EXISTS router_networks (
    reporter_id BIGINT       NOT NULL REFERENCES devices(id) ON DELETE CASCADE,
    cidr        CIDR         NOT NULL,
    gateway     INET,
    iface       VARCHAR(64),
    vlan        INTEGER CHECK (vlan BETWEEN 1 AND 4094),
    comment     VARCHAR(255),
    dynamic     BOOLEAN      NOT NULL DEFAULT false,
    disabled    BOOLEAN      NOT NULL DEFAULT false,
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now(),
    PRIMARY KEY (reporter_id, cidr)
);
