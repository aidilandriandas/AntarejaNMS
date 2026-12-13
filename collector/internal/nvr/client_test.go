package nvr

import (
	"context"
	"crypto/md5" //nolint:gosec
	"encoding/hex"
	"fmt"
	"net/http"
	"net/http/httptest"
	"strings"
	"sync"
	"testing"
	"time"
)

// fakeNVR meniru NVR Hikvision: HTTP Digest MD5 qop=auth, XML ISAPI dengan namespace.
type fakeNVR struct {
	mu       sync.Mutex
	channels string
	status   string
	pass     string
	logins   int
}

const ns = `xmlns="http://www.hikvision.com/ver20/XMLSchema" version="2.0"`

func chanXML(items ...string) string {
	return `<?xml version="1.0" encoding="UTF-8"?><InputProxyChannelList ` + ns + `>` + strings.Join(items, "") + `</InputProxyChannelList>`
}

func ch(id int, name, ip string) string {
	return fmt.Sprintf(`<InputProxyChannel><id>%d</id><name>%s</name><sourceInputPortDescriptor><proxyProtocol>HIKVISION</proxyProtocol>`+
		`<addressingFormatType>ipaddress</addressingFormatType><ipAddress>%s</ipAddress><managePortNo>8000</managePortNo><srcInputPort>1</srcInputPort>`+
		`<userName>admin</userName></sourceInputPortDescriptor></InputProxyChannel>`, id, name, ip)
}

func statusXML(online map[int]bool) string {
	var b strings.Builder
	b.WriteString(`<?xml version="1.0" encoding="UTF-8"?><InputProxyChannelStatusList ` + ns + `>`)
	for id, on := range online {
		fmt.Fprintf(&b, `<InputProxyChannelStatus><id>%d</id><online>%v</online><chanDetectResult>connect</chanDetectResult></InputProxyChannelStatus>`, id, on)
	}
	b.WriteString(`</InputProxyChannelStatusList>`)
	return b.String()
}

func md5hex(s string) string { x := md5.Sum([]byte(s)); return hex.EncodeToString(x[:]) } //nolint:gosec

func (f *fakeNVR) handler() http.Handler {
	const realm, nonce = "DS-NVR", "abc123nonce"
	return http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		f.mu.Lock()
		defer f.mu.Unlock()
		a := r.Header.Get("Authorization")
		ok := false
		if strings.HasPrefix(a, "Digest ") {
			p := parseParams(strings.TrimPrefix(a, "Digest "))
			ha1 := md5hex(p["username"] + ":" + realm + ":" + f.pass)
			ha2 := md5hex(r.Method + ":" + p["uri"])
			want := md5hex(ha1 + ":" + nonce + ":" + p["nc"] + ":" + p["cnonce"] + ":" + p["qop"] + ":" + ha2)
			ok = p["username"] == "admin" && p["nonce"] == nonce && p["uri"] == r.URL.RequestURI() && p["response"] == want && p["qop"] == "auth"
		}
		if !ok {
			f.logins++
			w.Header().Set("WWW-Authenticate", fmt.Sprintf(`Digest qop="auth", realm=%q, nonce=%q, stale="FALSE"`, realm, nonce))
			w.WriteHeader(http.StatusUnauthorized)
			return
		}
		w.Header().Set("Content-Type", "application/xml")
		switch r.URL.Path {
		case "/ISAPI/ContentMgmt/InputProxy/channels":
			fmt.Fprint(w, f.channels)
		case "/ISAPI/ContentMgmt/InputProxy/channels/status":
			fmt.Fprint(w, f.status)
		default:
			http.NotFound(w, r)
		}
	})
}

func TestChannelsDigest(t *testing.T) {
	f := &fakeNVR{pass: "Rahasia-1", channels: chanXML(ch(1, "TOS HAULING - INDOOR", "10.24.26.11"), ch(2, "KOPPA 04", "10.24.26.14")),
		status: statusXML(map[int]bool{1: true, 2: false})}
	srv := httptest.NewServer(f.handler())
	defer srv.Close()
	c := NewClient(srv.URL, "admin", "Rahasia-1", 5*time.Second)
	got, err := c.Channels(context.Background())
	if err != nil {
		t.Fatal(err)
	}
	if len(got) != 2 || got[0].ID != 1 || got[0].Name != "TOS HAULING - INDOOR" || got[0].IP != "10.24.26.11" || got[0].Protocol != "HIKVISION" {
		t.Fatalf("%+v", got)
	}
	if got[0].Online == nil || !*got[0].Online || got[1].Online == nil || *got[1].Online {
		t.Fatalf("status: %+v %+v", got[0].Online, got[1].Online)
	}
	// Tantangan dipakai ulang: pembacaan kedua tidak perlu ditolak dulu
	before := f.logins
	if _, err := c.Channels(context.Background()); err != nil || f.logins != before {
		t.Fatalf("login ulang %d -> %d, %v", before, f.logins, err)
	}

	bad := NewClient(srv.URL, "admin", "salah", 5*time.Second)
	if _, err := bad.Channels(context.Background()); err != ErrAuth {
		t.Fatalf("password salah: %v", err)
	}
}

func TestParseParams(t *testing.T) {
	p := parseParams(`qop="auth,auth-int", realm="IP, Camera", nonce=abc, opaque=""`)
	if p["qop"] != "auth,auth-int" || p["realm"] != "IP, Camera" || p["nonce"] != "abc" || p["opaque"] != "" {
		t.Fatalf("%+v", p)
	}
}
