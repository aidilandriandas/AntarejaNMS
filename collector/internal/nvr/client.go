// Package nvr membaca daftar kamera (channel IP) dari NVR Hikvision lewat ISAPI. Hanya GET, tidak ada perintah
// yang mengubah NVR.
//
// Endpoint (dipakai juga oleh template NVR Hikvision di zabbix/community-templates dan pustaka pyHik):
//   - GET /ISAPI/ContentMgmt/InputProxy/channels         InputProxyChannelList: id, name,
//     sourceInputPortDescriptor (proxyProtocol, addressingFormatType, ipAddress, model, firmwareVersion)
//   - GET /ISAPI/ContentMgmt/InputProxy/channels/status  InputProxyChannelStatusList: id, online
//
// Login HTTP Digest (RFC 7616, MD5 atau SHA-256, qop=auth); Basic hanya bila NVR memintanya.
package nvr

import (
	"context"
	"crypto/md5" //nolint:gosec // dipakai oleh skema HTTP Digest, bukan untuk menyimpan rahasia
	"crypto/rand"
	"crypto/sha256"
	"crypto/tls"
	"encoding/hex"
	"encoding/xml"
	"errors"
	"fmt"
	"hash"
	"io"
	"net/http"
	"strings"
	"sync"
	"time"
)

var (
	ErrAuth        = errors.New("login NVR ditolak")
	ErrUnsupported = errors.New("NVR tidak mendukung daftar kamera ISAPI")
)

type Client struct {
	Base, User, Pass string
	HTTP             *http.Client

	mu    sync.Mutex
	chal  map[string]string // tantangan Digest terakhir (dipakai ulang dengan nc bertambah)
	nc    int
	basic bool
}

func NewClient(base, user, pass string, timeout time.Duration) *Client {
	tr := http.DefaultTransport.(*http.Transport).Clone()
	// NVR memakai sertifikat bawaan pabrik; yang dibaca hanya daftar kamera
	tr.TLSClientConfig = &tls.Config{InsecureSkipVerify: true} //nolint:gosec
	// NVR ada di LAN: sambung langsung, jangan lewat proxy HTTP(S) dari variabel lingkungan
	tr.Proxy = nil
	return &Client{Base: strings.TrimRight(base, "/"), User: user, Pass: pass,
		HTTP: &http.Client{Timeout: timeout, Transport: tr,
			CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}}
}

// Channel satu kamera IP di NVR.
type Channel struct {
	ID       int
	Name     string
	IP       string
	Protocol string
	Model    string
	Online   *bool
}

type channelList struct {
	Channels []struct {
		ID   int    `xml:"id"`
		Name string `xml:"name"`
		Src  struct {
			Protocol   string `xml:"proxyProtocol"`
			Addressing string `xml:"addressingFormatType"`
			IP         string `xml:"ipAddress"`
			Host       string `xml:"hostName"`
			Model      string `xml:"model"`
		} `xml:"sourceInputPortDescriptor"`
	} `xml:"InputProxyChannel"`
}

type statusList struct {
	Status []struct {
		ID     int    `xml:"id"`
		Online string `xml:"online"`
	} `xml:"InputProxyChannelStatus"`
}

// Channels membaca daftar kamera lalu statusnya. Status yang gagal dibaca tidak menggagalkan daftar.
func (c *Client) Channels(ctx context.Context) ([]Channel, error) {
	body, err := c.get(ctx, "/ISAPI/ContentMgmt/InputProxy/channels")
	if err != nil {
		return nil, err
	}
	var l channelList
	if err := xml.Unmarshal(body, &l); err != nil {
		return nil, fmt.Errorf("jawaban NVR bukan daftar kamera ISAPI: %w", err)
	}
	out := make([]Channel, 0, len(l.Channels))
	idx := map[int]int{}
	for _, ch := range l.Channels {
		if ch.ID <= 0 {
			continue
		}
		ip := strings.TrimSpace(ch.Src.IP)
		if ip == "" {
			ip = strings.TrimSpace(ch.Src.Host)
		}
		idx[ch.ID] = len(out)
		out = append(out, Channel{ID: ch.ID, Name: strings.TrimSpace(ch.Name), IP: ip, Protocol: strings.TrimSpace(ch.Src.Protocol), Model: strings.TrimSpace(ch.Src.Model)})
	}
	if sb, err := c.get(ctx, "/ISAPI/ContentMgmt/InputProxy/channels/status"); err == nil {
		var s statusList
		if xml.Unmarshal(sb, &s) == nil {
			for _, st := range s.Status {
				i, ok := idx[st.ID]
				if !ok {
					continue
				}
				switch strings.ToLower(strings.TrimSpace(st.Online)) {
				case "true":
					v := true
					out[i].Online = &v
				case "false":
					v := false
					out[i].Online = &v
				}
			}
		}
	}
	return out, nil
}

func (c *Client) get(ctx context.Context, path string) ([]byte, error) {
	for attempt := 0; attempt < 2; attempt++ {
		req, err := http.NewRequestWithContext(ctx, http.MethodGet, c.Base+path, nil)
		if err != nil {
			return nil, err
		}
		c.authorize(req)
		resp, err := c.HTTP.Do(req)
		if err != nil {
			return nil, err
		}
		body, err := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
		resp.Body.Close()
		if err != nil {
			return nil, err
		}
		switch {
		case resp.StatusCode == http.StatusOK:
			return body, nil
		case resp.StatusCode == http.StatusUnauthorized && attempt == 0 && c.challenge(resp.Header.Values("WWW-Authenticate")):
			continue // tantangan baru diterima, ulangi dengan login
		case resp.StatusCode == http.StatusUnauthorized:
			return nil, ErrAuth
		case resp.StatusCode == http.StatusForbidden:
			return nil, errors.New("akun NVR tidak punya izin membaca daftar kamera (403)")
		case resp.StatusCode == http.StatusNotFound || resp.StatusCode == http.StatusNotImplemented:
			return nil, ErrUnsupported
		case resp.StatusCode >= 300 && resp.StatusCode < 400:
			return nil, fmt.Errorf("NVR mengalihkan ke %s (cek HTTP atau HTTPS dan port)", resp.Header.Get("Location"))
		default:
			return nil, fmt.Errorf("NVR menjawab HTTP %d", resp.StatusCode)
		}
	}
	return nil, ErrAuth
}

// challenge menyimpan tantangan Digest (atau Basic) dari header WWW-Authenticate.
func (c *Client) challenge(headers []string) bool {
	c.mu.Lock()
	defer c.mu.Unlock()
	for _, h := range headers {
		scheme, rest, _ := strings.Cut(strings.TrimSpace(h), " ")
		switch strings.ToLower(scheme) {
		case "digest":
			p := parseParams(rest)
			alg := strings.ToUpper(p["algorithm"])
			if p["nonce"] == "" || (alg != "" && alg != "MD5" && alg != "SHA-256") {
				continue
			}
			c.chal, c.nc, c.basic = p, 0, false
			return true
		case "basic":
			c.chal, c.basic = nil, true
			return true
		}
	}
	return false
}

func (c *Client) authorize(req *http.Request) {
	c.mu.Lock()
	defer c.mu.Unlock()
	if c.basic {
		req.SetBasicAuth(c.User, c.Pass)
		return
	}
	if c.chal == nil {
		return
	}
	p := c.chal
	alg := strings.ToUpper(p["algorithm"])
	var h func() hash.Hash = md5.New
	if alg == "SHA-256" {
		h = sha256.New
	}
	sum := func(s string) string {
		x := h()
		x.Write([]byte(s))
		return hex.EncodeToString(x.Sum(nil))
	}
	uri := req.URL.RequestURI()
	ha1 := sum(c.User + ":" + p["realm"] + ":" + c.Pass)
	ha2 := sum(req.Method + ":" + uri)
	c.nc++
	nc := fmt.Sprintf("%08x", c.nc)
	cnonce := randHex(8)
	var resp string
	qop := ""
	for _, q := range strings.Split(p["qop"], ",") {
		if strings.TrimSpace(q) == "auth" {
			qop = "auth"
		}
	}
	if qop != "" {
		resp = sum(ha1 + ":" + p["nonce"] + ":" + nc + ":" + cnonce + ":" + qop + ":" + ha2)
	} else {
		resp = sum(ha1 + ":" + p["nonce"] + ":" + ha2)
	}
	v := fmt.Sprintf(`Digest username=%q, realm=%q, nonce=%q, uri=%q, response=%q`, c.User, p["realm"], p["nonce"], uri, resp)
	if alg != "" {
		v += ", algorithm=" + alg
	}
	if p["opaque"] != "" {
		v += fmt.Sprintf(", opaque=%q", p["opaque"])
	}
	if qop != "" {
		v += fmt.Sprintf(", qop=%s, nc=%s, cnonce=%q", qop, nc, cnonce)
	}
	req.Header.Set("Authorization", v)
}

// parseParams membaca key="value", key=value yang dipisah koma (nilai berkutip boleh berisi koma).
func parseParams(s string) map[string]string {
	out := map[string]string{}
	for s = strings.TrimSpace(s); s != ""; {
		k, rest, ok := strings.Cut(s, "=")
		if !ok {
			break
		}
		k = strings.ToLower(strings.TrimSpace(k))
		rest = strings.TrimSpace(rest)
		var v string
		if strings.HasPrefix(rest, `"`) {
			end := strings.Index(rest[1:], `"`)
			if end < 0 {
				v, rest = rest[1:], ""
			} else {
				v, rest = rest[1:1+end], rest[2+end:]
			}
			_, rest, _ = strings.Cut(rest, ",")
		} else {
			v, rest, _ = strings.Cut(rest, ",")
		}
		out[k] = strings.TrimSpace(v)
		s = strings.TrimSpace(rest)
	}
	return out
}

func randHex(n int) string {
	b := make([]byte, n)
	_, _ = rand.Read(b)
	return hex.EncodeToString(b)
}
