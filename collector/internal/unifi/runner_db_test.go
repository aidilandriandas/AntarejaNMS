package unifi

import (
	"context"
	"io"
	"log/slog"
	"net/http/httptest"
	"strings"
	"testing"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
)

func TestRunnerSimpanTautkanDanKejadian(t *testing.T) {
	db := dbtest.Open(t)
	ctx := context.Background()
	box, err := secret.New("base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=")
	if err != nil {
		t.Fatal(err)
	}
	enc, _ := box.Encrypt("rahasia")
	f := &fake{devices: twoDevices}
	srv := httptest.NewTLSServer(f.handler())
	defer srv.Close()

	site := dbtest.ID(t, db, `INSERT INTO sites (code, name) VALUES ('PIT', 'Pit') RETURNING id`)
	// switch sudah terdaftar dengan IP yang sama: ditautkan, bukan dibuat baru
	sw := dbtest.ID(t, db, `INSERT INTO devices (name, host) VALUES ('SW Workshop', '10.9.0.12') RETURNING id`)
	ctl := dbtest.ID(t, db, `INSERT INTO unifi_controllers (name, url, username, password_enc, site_id) VALUES ('Kantor', $1, 'antareja', $2, $3) RETURNING id`, srv.URL, enc, site)
	r := &Runner{DB: db, Box: box, Log: slog.New(slog.NewTextHandler(io.Discard, nil))}

	res, err := r.RunOne(ctx, ctl)
	if err != nil || !res.OK || res.Devices != 2 || res.Added != 1 || res.Offline != 1 {
		t.Fatalf("%+v %v", res, err)
	}
	var nSta, weak int
	if err := db.QueryRow(ctx, `SELECT clients, weak_dbm FROM unifi_ap_signal WHERE controller_id = $1 AND ap_mac = 'aa:bb:cc:00:00:01'`, ctl).Scan(&nSta, &weak); err != nil || nSta != 10 || weak != -79 {
		t.Fatalf("sinyal AP: %d %d %v", nSta, weak, err)
	}
	var apID, apSite int64
	var cat string
	var snmp bool
	if err := db.QueryRow(ctx, `SELECT d.id, d.site_id, d.category, d.snmp_enabled FROM unifi_devices u JOIN devices d ON d.id = u.device_id WHERE u.mac = 'aa:bb:cc:00:00:01'`).Scan(&apID, &apSite, &cat, &snmp); err != nil {
		t.Fatal(err)
	}
	if apSite != site || cat != "wireless" || snmp {
		t.Fatalf("AP otomatis: site %d kategori %s snmp %v", apSite, cat, snmp)
	}

	// Dengan community SNMP di controller, perangkat baru langsung memakai SNMP v2c
	comm, _ := box.Encrypt("antareja-ro")
	dbtest.Exec(t, db, `UPDATE unifi_controllers SET snmp_community_enc = $1 WHERE id = $2`, comm, ctl)
	f.devices = strings.Replace(twoDevices, `"mac":"aa:bb:cc:00:00:02"`, `"mac":"aa:bb:cc:00:00:03"`, 1)
	f.devices = strings.Replace(f.devices, `"10.9.0.12"`, `"10.9.0.13"`, 1)
	if err := r.Run(ctx); err != nil {
		t.Fatal(err)
	}
	var ver, commEnc string
	if err := db.QueryRow(ctx, `SELECT d.snmp_enabled, d.snmp_version, d.snmp_community_enc FROM unifi_devices u JOIN devices d ON d.id = u.device_id WHERE u.mac = 'aa:bb:cc:00:00:03'`).Scan(&snmp, &ver, &commEnc); err != nil {
		t.Fatal(err)
	}
	if plain, _ := box.Decrypt(commEnc); !snmp || ver != "2c" || plain != "antareja-ro" {
		t.Fatalf("snmp %v %s %q", snmp, ver, plain)
	}
	dbtest.Exec(t, db, `UPDATE unifi_controllers SET snmp_community_enc = NULL WHERE id = $1`, ctl)
	f.devices = twoDevices
	if err := r.Run(ctx); err != nil {
		t.Fatal(err)
	}
	var swLink int64
	var clients *int
	_ = db.QueryRow(ctx, `SELECT device_id, clients FROM unifi_devices WHERE mac = 'aa:bb:cc:00:00:02'`).Scan(&swLink, &clients)
	if swLink != sw || clients != nil {
		t.Fatalf("switch tertaut ke %d, klien %v", swLink, clients)
	}
	var st, cnt int
	var status string
	_ = db.QueryRow(ctx, `SELECT status, device_count FROM unifi_controllers WHERE id = $1`, ctl).Scan(&status, &cnt)
	if status != "ok" || cnt != 2 {
		t.Fatalf("controller %s %d", status, cnt)
	}

	// switch tersambung lagi, AP dihapus dari controller
	f.devices = `[{"mac":"aa:bb:cc:00:00:02","name":"SW","model":"US8P60","type":"usw","ip":"10.9.0.12","state":1,"adopted":true,"num_sta":3}]`
	if err := r.Run(ctx); err != nil {
		t.Fatal(err)
	}
	_ = db.QueryRow(ctx, `SELECT state FROM unifi_devices WHERE mac = 'aa:bb:cc:00:00:02'`).Scan(&st)
	if st != 1 {
		t.Fatalf("state %d", st)
	}
	var n int
	_ = db.QueryRow(ctx, `SELECT count(*) FROM unifi_devices`).Scan(&n)
	if n != 1 {
		t.Fatalf("perangkat yang dihapus dari controller masih ada: %d", n)
	}
	_ = db.QueryRow(ctx, `SELECT count(*) FROM events WHERE device_id = $1 AND kind = 'unifi_up'`, sw).Scan(&n)
	if n != 1 {
		t.Fatalf("kejadian unifi_up: %d", n)
	}
	if f.logins.Load() != 1 {
		t.Fatalf("sesi tidak dipakai ulang: %d login", f.logins.Load())
	}

	// password salah: status error, data perangkat tetap
	bad, _ := box.Encrypt("salah")
	dbtest.Exec(t, db, `UPDATE unifi_controllers SET password_enc = $1 WHERE id = $2`, bad, ctl)
	res, _ = r.RunOne(ctx, ctl)
	_ = db.QueryRow(ctx, `SELECT status FROM unifi_controllers WHERE id = $1`, ctl).Scan(&status)
	if res.OK || status != "error" {
		t.Fatalf("%+v %s", res, status)
	}
	_ = db.QueryRow(ctx, `SELECT count(*) FROM unifi_devices`).Scan(&n)
	if n != 1 {
		t.Fatal("data perangkat terhapus saat controller gagal")
	}
}
