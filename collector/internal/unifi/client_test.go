package unifi

import (
	"context"
	"encoding/json"
	"errors"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync/atomic"
	"testing"
	"time"
)

// fake meniru controller: os=true untuk UniFi OS (login /api/auth/login, API di /proxy/network).
type fake struct {
	os      bool
	devices string
	logins  atomic.Int32
	expire  atomic.Bool // sesi dianggap habis sekali
}

func (f *fake) handler() http.Handler {
	prefix := ""
	if f.os {
		prefix = "/proxy/network"
	}
	mux := http.NewServeMux()
	mux.HandleFunc("GET /{$}", func(w http.ResponseWriter, _ *http.Request) {
		if f.os {
			_, _ = w.Write([]byte(`<html><head><title>UniFi OS</title></head></html>`))
			return
		}
		_, _ = w.Write([]byte(`<html><head><base href="/manage/"></head></html>`))
	})
	login := func(w http.ResponseWriter, r *http.Request) {
		var b map[string]string
		_ = json.NewDecoder(r.Body).Decode(&b)
		if b["username"] != "antareja" || b["password"] != "rahasia" {
			w.WriteHeader(http.StatusBadRequest)
			_, _ = w.Write([]byte(`{"meta":{"rc":"error","msg":"api.err.Invalid"},"data":[]}`))
			return
		}
		f.logins.Add(1)
		http.SetCookie(w, &http.Cookie{Name: "sesi", Value: "ok", Path: "/"})
		_, _ = w.Write([]byte(`{"meta":{"rc":"ok"},"data":[]}`))
	}
	if f.os {
		mux.HandleFunc("POST /api/auth/login", login)
	} else {
		mux.HandleFunc("POST /api/login", login)
	}
	mux.HandleFunc("GET "+prefix+"/api/s/{site}/stat/device", func(w http.ResponseWriter, r *http.Request) {
		if ck, err := r.Cookie("sesi"); err != nil || ck.Value != "ok" || f.expire.CompareAndSwap(true, false) {
			w.WriteHeader(http.StatusUnauthorized)
			_, _ = w.Write([]byte(`{"meta":{"rc":"error","msg":"api.err.LoginRequired"},"data":[]}`))
			return
		}
		if r.PathValue("site") != "default" {
			_, _ = w.Write([]byte(`{"meta":{"rc":"error","msg":"api.err.NoSiteContext"},"data":[]}`))
			return
		}
		_, _ = w.Write([]byte(`{"meta":{"rc":"ok"},"data":` + f.devices + `}`))
	})
	mux.HandleFunc("GET "+prefix+"/api/s/{site}/stat/health", func(w http.ResponseWriter, r *http.Request) {
		_, _ = w.Write([]byte(`{"meta":{"rc":"ok"},"data":[{"subsystem":"wlan","status":"ok","num_ap":3},{"subsystem":"WAN","status":"Unknown"},{"subsystem":"vpn","status":"unknown"},{"status":"ok"}]}`))
	})
	return mux
}

const twoDevices = `[
 {"mac":"AA:BB:CC:00:00:01","name":"AP Workshop","model":"U6LR","type":"uap","ip":"10.9.0.11","version":"6.6.77","state":1,"adopted":true,"uptime":3600,"num_sta":12,"satisfaction":97,"last_seen":1700000000,"upgradable":true,"upgrade_to_firmware":"6.7.10"},
 {"mac":"aa:bb:cc:00:00:02","name":"","model":"US8P60","type":"usw","ip":"10.9.0.12","version":"7.1.26","state":0,"adopted":true,"uptime":0,"last_seen":1690000000}
]`

func TestClientSoftwareBiasa(t *testing.T) {
	f := &fake{devices: twoDevices}
	srv := httptest.NewTLSServer(f.handler())
	defer srv.Close()
	c := NewClient(srv.URL, "", "antareja", "rahasia", false, 5*time.Second)
	devs, err := c.Devices(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if c.UnifiOS {
		t.Fatal("software biasa terdeteksi sebagai UniFi OS")
	}
	if len(devs) != 2 || devs[0].MAC != "aa:bb:cc:00:00:01" || *devs[0].NumSta != 12 || devs[1].NumSta != nil || devs[1].State != 0 {
		t.Fatalf("%+v", devs)
	}
	// sesi dipakai ulang, lalu login ulang sekali saat sesi habis
	_, _ = c.Devices(context.Background())
	f.expire.Store(true)
	if _, err := c.Devices(context.Background()); err != nil {
		t.Fatal(err)
	}
	if n := f.logins.Load(); n != 2 {
		t.Fatalf("login %d kali, harusnya 2", n)
	}
}

func TestClientUnifiOS(t *testing.T) {
	f := &fake{os: true, devices: twoDevices}
	srv := httptest.NewTLSServer(f.handler())
	defer srv.Close()
	c := NewClient(srv.URL, "default", "antareja", "rahasia", false, 5*time.Second)
	devs, err := c.Devices(context.Background())
	if err != nil || len(devs) != 2 || !c.UnifiOS {
		t.Fatalf("%v %d %v", err, len(devs), c.UnifiOS)
	}
}

func TestClientGalat(t *testing.T) {
	f := &fake{devices: twoDevices}
	srv := httptest.NewTLSServer(f.handler())
	defer srv.Close()
	ctx := context.Background()

	if _, err := NewClient(srv.URL, "", "antareja", "salah", false, 5*time.Second).Devices(ctx); !errors.Is(err, ErrAuth) {
		t.Fatalf("password salah: %v", err)
	}
	if _, err := NewClient(srv.URL, "tambang", "antareja", "rahasia", false, 5*time.Second).Devices(ctx); err == nil || !strings.Contains(err.Error(), "tambang") {
		t.Fatalf("site salah: %v", err)
	}
	// verifikasi sertifikat aktif: sertifikat tes tidak dipercaya
	_, err := NewClient(srv.URL, "", "antareja", "rahasia", true, 5*time.Second).Devices(ctx)
	if err == nil || !strings.Contains(friendly(err), "sertifikat") {
		t.Fatalf("sertifikat: %v", err)
	}
}

func TestOfflineDanKategori(t *testing.T) {
	for s, want := range map[int]bool{0: true, 1: false, 4: false, 5: false, 6: true, 9: true, 11: true} {
		if Offline(s) != want {
			t.Fatalf("state %d", s)
		}
	}
	if Category("uap") != "wireless" || Category("usw") != "access" || Category("udm") != "firewall" || Category("uck") != "other" {
		t.Fatal("kategori")
	}
}

func TestClientHealthDanUpgrade(t *testing.T) {
	f := &fake{devices: twoDevices}
	srv := httptest.NewTLSServer(f.handler())
	defer srv.Close()
	c := NewClient(srv.URL, "", "antareja", "rahasia", false, 5*time.Second)
	devs, err := c.Devices(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if !devs[0].Upgradable || devs[0].UpgradeTo != "6.7.10" || devs[1].Upgradable {
		t.Fatalf("%+v", devs)
	}
	hs, err := c.Health(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(hs) != 3 || hs[1].Subsystem != "wan" || hs[1].Status != "unknown" {
		t.Fatalf("%+v", hs)
	}
}
