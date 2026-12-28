package ipmap

import (
	"context"
	"crypto/ed25519"
	"crypto/rand"
	"encoding/binary"
	"io"
	"log/slog"
	"net"
	"net/http"
	"net/http/httptest"
	"net/url"
	"strconv"
	"sync"
	"testing"
	"time"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
	"golang.org/x/crypto/ssh"
)

// fakeRouterOS: server SSH yang menjawab dua perintah print mapping IP dan mencatat perintah yang diterima.
func fakeRouterOS(t *testing.T) (port int, cmds func() []string) {
	_, priv, _ := ed25519.GenerateKey(rand.Reader)
	signer, _ := ssh.NewSignerFromKey(priv)
	cfg := &ssh.ServerConfig{PasswordCallback: func(c ssh.ConnMetadata, p []byte) (*ssh.Permissions, error) {
		if c.User() == "nms-read" && string(p) == "pw-baca" {
			return nil, nil
		}
		return nil, ssh.ErrNoAuth
	}}
	cfg.AddHostKey(signer)
	ln, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { ln.Close() })
	var mu sync.Mutex
	var seen []string
	answers := map[string]string{
		MikroTikCommands[0]: " 0   address=10.24.5.20 mac-address=BC:BA:C2:11:22:33 server=dhcp1 status=bound host-name=HIKVISION comment=\"CCTV PIT A\"\n 1 D address=10.24.5.31 mac-address=AA:BB:CC:DD:EE:01 server=dhcp1 status=bound host-name=PC-ADMIN\n",
		MikroTikCommands[1]: " 0 DC address=10.24.5.1 mac-address=00:0C:29:AA:BB:CC interface=bridge\n",
		QueueCommand:        " 0    name=\"WIFI\" target=10.24.5.0/24 parent=none queue=pcq-upload-default/pcq-download-default limit-at=0/0 max-limit=10M/20M\n",
		AddressCommand:      " 0   ;;; WiFi tamu\n     address=10.24.5.1/24 network=10.24.5.0 interface=vlan5\n 1 D address=203.0.113.9/29 network=203.0.113.8 interface=ether1\n",
		VlanCommand:         " 0 R name=vlan5 mtu=1500 vlan-id=5 interface=bridge\n",
	}
	go func() {
		for {
			c, err := ln.Accept()
			if err != nil {
				return
			}
			go func(c net.Conn) {
				_, chans, reqs, err := ssh.NewServerConn(c, cfg)
				if err != nil {
					return
				}
				go ssh.DiscardRequests(reqs)
				for nc := range chans {
					ch, rq, _ := nc.Accept()
					go func() {
						for r := range rq {
							if r.Type != "exec" {
								r.Reply(false, nil)
								continue
							}
							cmd := string(r.Payload[4:])
							mu.Lock()
							seen = append(seen, cmd)
							mu.Unlock()
							r.Reply(true, nil)
							ch.Write([]byte(answers[cmd]))
							st := make([]byte, 4)
							binary.BigEndian.PutUint32(st, 0)
							ch.SendRequest("exit-status", false, st)
							ch.Close()
						}
					}()
				}
			}(c)
		}
	}()
	return ln.Addr().(*net.TCPAddr).Port, func() []string { mu.Lock(); defer mu.Unlock(); return append([]string(nil), seen...) }
}

func TestRunnerDB(t *testing.T) {
	db := dbtest.Open(t)
	ctx := context.Background()
	box, err := secret.New("base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=")
	if err != nil {
		t.Fatal(err)
	}
	pw, _ := box.Encrypt("pw-baca")
	tok, _ := box.Encrypt("tok-forti")

	sshPort, cmds := fakeRouterOS(t)
	mt := dbtest.ID(t, db, `INSERT INTO devices (name, host, ssh_user, ssh_port, ssh_password_enc, ipmap_enabled, ipmap_kind)
		VALUES ('ROUTER MT', '127.0.0.1', 'nms-read', $1, $2, true, 'mikrotik') RETURNING id`, sshPort, pw)

	var auth string
	fg := httptest.NewTLSServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		auth = r.Header.Get("Authorization")
		if auth != "Bearer tok-forti" {
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		switch r.URL.Path {
		case "/api/v2/monitor/system/dhcp":
			io.WriteString(w, `{"results":[{"ip":"10.24.19.50","mac":"aa:bb:cc:00:11:22","hostname":"LAPTOP-ICT","interface":"port5","status":"leased","type":"ipv4"}]}`)
		case "/api/v2/cmdb/system/interface":
			io.WriteString(w, `{"results":[{"name":"port5","ip":"10.24.19.1 255.255.255.0","alias":"LAN ICT"}]}`)
		case "/api/v2/monitor/network/arp":
			io.WriteString(w, `{"results":[{"ip":"103.88.153.250","mac":"00:11:22:33:44:55","interface":"port15"}]}`)
		default:
			w.WriteHeader(http.StatusNotFound)
		}
	}))
	defer fg.Close()
	u, _ := url.Parse(fg.URL)
	fport, _ := strconv.Atoi(u.Port())
	fgID := dbtest.ID(t, db, `INSERT INTO devices (name, host, ipmap_enabled, ipmap_kind, ipmap_port, ipmap_token_enc)
		VALUES ('FORTIGATE', '127.0.0.1', true, 'fortigate', $1, $2) RETURNING id`, fport, tok)

	r := &Runner{DB: db, Box: box, Log: slog.New(slog.NewTextHandler(io.Discard, nil)), Timeout: 5 * time.Second}
	if err := r.Run(ctx); err != nil {
		t.Fatal(err)
	}
	if c := cmds(); len(c) != 5 || c[0] != QueueCommand || c[1] != AddressCommand || c[2] != VlanCommand || c[3] != MikroTikCommands[0] || c[4] != MikroTikCommands[1] {
		t.Fatalf("perintah SSH: %v", c)
	}
	state := func(id int64) (ok bool, n int, errMsg, fp, hk string) {
		_ = db.QueryRow(ctx, `SELECT COALESCE(ipmap_ok, false), COALESCE(ipmap_count, 0), COALESCE(ipmap_error, ''), COALESCE(ipmap_tls_fp, ''), COALESCE(ssh_hostkey, '') FROM devices WHERE id = $1`, id).
			Scan(&ok, &n, &errMsg, &fp, &hk)
		return
	}
	if ok, n, e, _, hk := state(mt); !ok || n != 3 || hk == "" {
		t.Fatalf("mikrotik: ok=%v n=%d err=%q hostkey=%q", ok, n, e, hk)
	}
	ok, n, e, fp, _ := state(fgID)
	if !ok || n != 2 || fp == "" || auth != "Bearer tok-forti" {
		t.Fatalf("fortigate: ok=%v n=%d err=%q fp=%q", ok, n, e, fp)
	}
	var qn string
	var qd int64
	_ = db.QueryRow(ctx, `SELECT name, max_down FROM router_queues WHERE reporter_id = $1`, mt).Scan(&qn, &qd)
	if qn != "WIFI" || qd != 20_000_000 {
		t.Errorf("queue tersimpan: %q %d", qn, qd)
	}
	var fn int
	_ = db.QueryRow(ctx, `SELECT count(*) FROM router_networks WHERE reporter_id = $1 AND cidr = '10.24.19.0/24' AND comment = 'LAN ICT'`, fgID).Scan(&fn)
	if fn != 1 {
		t.Errorf("subnet FortiGate tidak tersimpan")
	}
	var gw, cm string
	var vl int
	_ = db.QueryRow(ctx, `SELECT host(gateway), comment, vlan FROM router_networks WHERE reporter_id = $1 AND cidr = '10.24.5.0/24'`, mt).Scan(&gw, &cm, &vl)
	if gw != "10.24.5.1" || cm != "WiFi tamu" || vl != 5 {
		t.Errorf("subnet router: %q %q %d", gw, cm, vl)
	}
	var name string
	_ = db.QueryRow(ctx, `SELECT name FROM ip_records WHERE ip = '10.24.5.20'`).Scan(&name)
	if name != "CCTV PIT A" {
		t.Errorf("catatan otomatis: %q", name)
	}

	// sertifikat berubah: ditolak, data lama tetap
	dbtest.Exec(t, db, `UPDATE devices SET ipmap_tls_fp = 'SHA256:lain', ipmap_requested = true WHERE id = $1`, fgID)
	if err := r.Run(ctx); err != nil {
		t.Fatal(err)
	}
	if ok, _, e, _, _ := state(fgID); ok || e != ErrCertChanged.Error()[:min(len(ErrCertChanged.Error()), 250)] {
		t.Errorf("sertifikat berubah harus gagal: ok=%v err=%q", ok, e)
	}
	// token salah
	bad, _ := box.Encrypt("salah")
	dbtest.Exec(t, db, `UPDATE devices SET ipmap_tls_fp = NULL, ipmap_token_enc = $2, ipmap_requested = true WHERE id = $1`, fgID, bad)
	_ = r.Run(ctx)
	if ok, _, e, _, _ := state(fgID); ok || e == "" {
		t.Errorf("token salah harus gagal: %q", e)
	}
	// tanpa permintaan dan belum 15 menit: tidak dibaca ulang
	before := len(cmds())
	_ = r.Run(ctx)
	if len(cmds()) != before {
		t.Error("router dibaca ulang sebelum waktunya")
	}
}
