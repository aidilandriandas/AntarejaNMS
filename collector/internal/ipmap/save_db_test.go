package ipmap

import (
	"context"
	"testing"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
)

func TestSaveDB(t *testing.T) {
	db := dbtest.Open(t)
	ctx := context.Background()
	r := dbtest.ID(t, db, `INSERT INTO devices (name, host) VALUES ('ROUTER 01', '10.24.19.1') RETURNING id`)
	dbtest.Exec(t, db, `INSERT INTO ip_records (ip, name, source) VALUES ('10.24.19.60', 'Catatan Excel', 'excel')`)
	n, err := Save(ctx, db, r, "ROUTER 01", []Entry{
		{IP: "10.24.19.50", Kind: "dhcp", MAC: "AA:BB:CC:00:11:22", Hostname: "LAPTOP-ICT"},
		{IP: "10.24.19.51", Kind: "dhcp", MAC: "AA:BB:CC:00:11:23", Comment: "CCTV GERBANG", Hostname: "HIK"},
		{IP: "10.24.19.52", Kind: "arp", MAC: "AA:BB:CC:00:11:24"},
		{IP: "10.24.19.60", Kind: "dhcp", MAC: "AA:BB:CC:00:11:25", Hostname: "TIMPA"},
		{IP: "10.24.19.50", Kind: "dhcp", MAC: "AA:BB:CC:00:11:22", Hostname: "LAPTOP-ICT"},
	})
	if err != nil || n != 4 {
		t.Fatalf("save: %d %v", n, err)
	}
	name := func(ip string) (s, src string) {
		_ = db.QueryRow(ctx, `SELECT COALESCE(name, ''), source FROM ip_records WHERE ip = $1::inet`, ip).Scan(&s, &src)
		return
	}
	if s, src := name("10.24.19.50"); s != "LAPTOP-ICT" || src != "auto" {
		t.Errorf("hostname: %q %q", s, src)
	}
	if s, _ := name("10.24.19.51"); s != "CCTV GERBANG" {
		t.Errorf("komentar didahulukan: %q", s)
	}
	if s, _ := name("10.24.19.52"); s != "" {
		t.Errorf("ARP tanpa nama tidak dicatat: %q", s)
	}
	if s, src := name("10.24.19.60"); s != "Catatan Excel" || src != "excel" {
		t.Errorf("catatan Excel tertimpa: %q %q", s, src)
	}
	// nama berubah di router ikut berubah
	if _, err := Save(ctx, db, r, "ROUTER 01", []Entry{{IP: "10.24.19.50", Kind: "dhcp", Hostname: "LAPTOP-ICT-2"}}); err != nil {
		t.Fatal(err)
	}
	if s, _ := name("10.24.19.50"); s != "LAPTOP-ICT-2" {
		t.Errorf("nama baru: %q", s)
	}
	// perangkat baru di IP itu mengambil alih catatan otomatis
	dbtest.Exec(t, db, `INSERT INTO devices (name, host, category) VALUES ('CCTV GERBANG UTAMA', '10.24.19.51', 'cctv')`)
	if s, src := name("10.24.19.51"); s != "CCTV GERBANG UTAMA" || src != "device" {
		t.Errorf("diambil alih perangkat: %q %q", s, src)
	}
	var seen int
	_ = db.QueryRow(ctx, `SELECT count(*) FROM ip_seen WHERE reporter_id = $1`, r).Scan(&seen)
	if seen != 4 {
		t.Errorf("ip_seen: %d", seen)
	}
}
