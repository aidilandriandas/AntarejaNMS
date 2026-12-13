package nvr

import (
	"context"
	"io"
	"log/slog"
	"net"
	"net/http/httptest"
	"strconv"
	"testing"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
)

func TestRunnerTambahKameraDanCCTV(t *testing.T) {
	db := dbtest.Open(t)
	ctx := context.Background()
	box, err := secret.New("base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=")
	if err != nil {
		t.Fatal(err)
	}
	enc, _ := box.Encrypt("Rahasia-1")
	f := &fakeNVR{pass: "Rahasia-1", channels: chanXML(ch(1, "TOS HAULING - INDOOR", "10.24.26.11"), ch(2, "KOPPA 04", "10.24.26.14"), ch(3, "", "0.0.0.0")),
		status: statusXML(map[int]bool{1: true, 2: true, 3: false})}
	srv := httptest.NewServer(f.handler())
	defer srv.Close()
	host, port, _ := net.SplitHostPort(srv.Listener.Addr().String())
	p, _ := strconv.Atoi(port)

	site := dbtest.ID(t, db, `INSERT INTO sites (code, name) VALUES ('PIK', 'Pik') RETURNING id`)
	nvrID := dbtest.ID(t, db, `INSERT INTO devices (name, host, site_id, category) VALUES ('NVR 2 - OFFICE', $1, $2, 'nvr') RETURNING id`, host, site)
	// kamera channel 2 sudah terdaftar: ditautkan, bukan dibuat baru
	koppa := dbtest.ID(t, db, `INSERT INTO devices (name, host, category) VALUES ('CH13 - KOPPA 04', '10.24.26.14', 'cctv') RETURNING id`)
	prof := dbtest.ID(t, db, `INSERT INTO camera_profiles (name, username, password_enc) VALUES ('NVR Hik', 'admin', $1) RETURNING id`, enc)
	if _, err := db.Exec(ctx, `INSERT INTO nvr_sources (device_id, profile_id, http_port) VALUES ($1, $2, $3)`, nvrID, prof, p); err != nil {
		t.Fatal(err)
	}
	r := &Runner{DB: db, Box: box, Log: slog.New(slog.NewTextHandler(io.Discard, nil))}

	res, err := r.RunOne(ctx, nvrID)
	if err != nil || !res.OK || res.Channels != 3 || res.Added != 1 || res.CCTV != 3 || res.Offline != 1 {
		t.Fatalf("%+v %v", res, err)
	}
	var camDev, camSite int64
	var cat string
	if err := db.QueryRow(ctx, `SELECT d.id, d.site_id, d.category FROM nvr_channels c JOIN devices d ON d.id = c.device_id WHERE c.nvr_device_id = $1 AND c.channel = 1`, nvrID).Scan(&camDev, &camSite, &cat); err != nil {
		t.Fatal(err)
	}
	if camSite != site || cat != "cctv" {
		t.Fatalf("kamera baru: site %d kategori %s", camSite, cat)
	}
	var linked int64
	_ = db.QueryRow(ctx, `SELECT device_id FROM nvr_channels WHERE nvr_device_id = $1 AND channel = 2`, nvrID).Scan(&linked)
	if linked != koppa {
		t.Fatalf("channel 2 harus tertaut ke perangkat yang ada, dapat %d", linked)
	}
	// IP 0.0.0.0 tidak jadi perangkat, tapi tetap tercatat dan masuk CCTV lewat NVR
	var nodev *int64
	_ = db.QueryRow(ctx, `SELECT device_id FROM nvr_channels WHERE nvr_device_id = $1 AND channel = 3`, nvrID).Scan(&nodev)
	if nodev != nil {
		t.Fatal("channel tanpa IP tidak boleh jadi perangkat")
	}
	var camHost string
	var camCh int
	var camProf int64
	if err := db.QueryRow(ctx, `SELECT host, channel, profile_id FROM cameras WHERE device_id = $1`, camDev).Scan(&camHost, &camCh, &camProf); err != nil {
		t.Fatal(err)
	}
	if camHost != host || camCh != 1 || camProf != prof {
		t.Fatalf("CCTV: %s ch %d profil %d", camHost, camCh, camProf)
	}

	// Pembacaan kedua: tidak ada duplikat; channel 1 terputus jadi kejadian; channel 3 hilang dari NVR
	f.mu.Lock()
	f.channels = chanXML(ch(1, "TOS HAULING - INDOOR", "10.24.26.11"), ch(2, "KOPPA 04", "10.24.26.14"))
	f.status = statusXML(map[int]bool{1: false, 2: true})
	f.mu.Unlock()
	res, err = r.RunOne(ctx, nvrID)
	if err != nil || !res.OK || res.Added != 0 || res.CCTV != 0 || res.Offline != 1 {
		t.Fatalf("kedua: %+v %v", res, err)
	}
	var nCam, nDev, nCh, nEv int
	_ = db.QueryRow(ctx, `SELECT count(*) FROM cameras`).Scan(&nCam)
	_ = db.QueryRow(ctx, `SELECT count(*) FROM devices WHERE category = 'cctv'`).Scan(&nDev)
	_ = db.QueryRow(ctx, `SELECT count(*) FROM nvr_channels`).Scan(&nCh)
	_ = db.QueryRow(ctx, `SELECT count(*) FROM events WHERE device_id = $1 AND kind = 'nvr_down'`, camDev).Scan(&nEv)
	if nCam != 3 || nDev != 2 || nCh != 2 || nEv != 1 {
		t.Fatalf("kamera %d perangkat %d channel %d kejadian %d", nCam, nDev, nCh, nEv)
	}

	// Password salah: status error, data lama tetap
	if _, err := db.Exec(ctx, `UPDATE camera_profiles SET password_enc = $1`, mustEnc(t, box, "salah")); err != nil {
		t.Fatal(err)
	}
	res, _ = r.RunOne(ctx, nvrID)
	var st string
	_ = db.QueryRow(ctx, `SELECT status FROM nvr_sources WHERE device_id = $1`, nvrID).Scan(&st)
	if res.OK || st != "error" {
		t.Fatalf("password salah: %+v status %s", res, st)
	}
}

func mustEnc(t *testing.T, b *secret.Box, s string) string {
	t.Helper()
	e, err := b.Encrypt(s)
	if err != nil {
		t.Fatal(err)
	}
	return e
}
