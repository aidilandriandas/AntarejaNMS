package problems

import (
	"context"
	"testing"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
)

func TestLoadUnifiSitesDB(t *testing.T) {
	db := dbtest.Open(t)
	srv := dbtest.ID(t, db, `INSERT INTO devices (name, host, status) VALUES ('Unifi Server', '10.24.19.5', 'up') RETURNING id`)
	gw := dbtest.ID(t, db, `INSERT INTO devices (name, host, status) VALUES ('UDM', '10.24.19.1', 'up') RETURNING id`)
	a := dbtest.ID(t, db, `INSERT INTO unifi_controllers (name, url, site, username, status, health)
		VALUES ('Kantor', 'https://10.24.19.5:8443', 'office', 'ro', 'ok', '[{"subsystem":"wan","status":"unknown"},{"subsystem":"lan","status":"ok"}]') RETURNING id`)
	b := dbtest.ID(t, db, `INSERT INTO unifi_controllers (name, url, username, status) VALUES ('Pit', 'https://unifi.pit.lokal', 'ro', 'ok') RETURNING id`)
	dbtest.Exec(t, db, `INSERT INTO unifi_devices (controller_id, mac, device_id, name, type, upgradable) VALUES
		($1, 'aa:00:00:00:00:01', NULL, 'AP Workshop', 'uap', true), ($1, 'aa:00:00:00:00:02', NULL, 'AP Gudang', 'uap', false),
		($2, 'aa:00:00:00:00:03', $3, 'UDM Pit', 'udm', false)`, a, b, gw)
	e := &Engine{DB: db}
	list, err := e.loadUnifiSites(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	got := map[int64]UnifiSite{}
	for _, u := range list {
		got[u.ControllerID] = u
	}
	if u := got[a]; u.AnchorID != srv || !u.Readable || u.Health["wan"] != "unknown" || len(u.Pending) != 1 || u.Pending[0] != "AP Workshop" {
		t.Fatalf("controller dengan host sama: %+v", u)
	}
	if u := got[b]; u.AnchorID != gw || u.Readable {
		t.Fatalf("tanpa host cocok pakai gateway, health NULL berarti belum terbaca: %+v", u)
	}
}
