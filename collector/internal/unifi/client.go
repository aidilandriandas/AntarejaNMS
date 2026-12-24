// Package unifi membaca status perangkat dari UniFi Network Controller (hanya baca).
//
// Alur login dan alamat API mengikuti perilaku controller yang terdokumentasi di pustaka klien
// sumber terbuka (Art-of-WiFi UniFi-API-client dan aiounifi, keduanya MIT); kode ini ditulis sendiri:
//   - GET / tanpa mengikuti redirect: 200 tanpa penanda <base href="/manage/"> berarti UniFi OS (UDM, Cloud Key Gen2+).
//   - Login: POST /api/login (software biasa) atau POST /api/auth/login (UniFi OS), body {"username","password"}.
//   - Daftar perangkat: GET /api/s/<site>/stat/device; di UniFi OS diawali /proxy/network.
//     Field upgradable dan upgrade_to_firmware menandai firmware baru yang tersedia.
//   - Kesehatan site: GET /api/s/<site>/stat/health, satu baris per subsystem (wlan, wan, www, lan, vpn) dengan
//     status "ok", "warning", "error", atau "unknown".
//   - Jawaban berbentuk {"meta":{"rc":"ok"|"error","msg":...},"data":[...]}.
//
// Klien hanya memakai GET setelah login. Tidak ada perintah yang mengubah controller atau perangkat.
package unifi

import (
	"bytes"
	"context"
	"crypto/tls"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"net/http/cookiejar"
	"net/url"
	"regexp"
	"strings"
	"time"
)

// ErrAuth: controller menolak login (user/password salah atau akun butuh MFA).
var ErrAuth = errors.New("login ditolak")

var standaloneMarker = regexp.MustCompile(`(?i)<base\s+href=["']/manage/["']`)

// Device satu perangkat dari stat/device. Field opsional memakai pointer.
type Device struct {
	MAC          string   `json:"mac"`
	Name         string   `json:"name"`
	Model        string   `json:"model"`
	Type         string   `json:"type"`
	IP           string   `json:"ip"`
	Version      string   `json:"version"`
	State        int      `json:"state"`
	Adopted      bool     `json:"adopted"`
	Disabled     bool     `json:"disabled"`
	Uptime       int64    `json:"uptime"`
	NumSta       *int     `json:"num_sta"`
	Satisfaction *int     `json:"satisfaction"`
	Temperature  *float64 `json:"general_temperature"`
	LastSeen     int64    `json:"last_seen"`
	Upgradable   bool     `json:"upgradable"`
	UpgradeTo    string   `json:"upgrade_to_firmware"`
}

// Subsystem satu baris stat/health.
type Subsystem struct {
	Subsystem string `json:"subsystem"`
	Status    string `json:"status"`
}

// Client sesi ke satu controller. Cookie sesi disimpan dan dipakai ulang antarputaran.
type Client struct {
	Base, Site, User, Pass string
	HTTP                   *http.Client

	UnifiOS  bool
	detected bool
	loggedIn bool
	csrf     string
}

// NewClient membuat klien. verifyTLS=false menerima sertifikat buatan sendiri (bawaan controller).
func NewClient(base, site, user, pass string, verifyTLS bool, timeout time.Duration) *Client {
	jar, _ := cookiejar.New(nil)
	tr := http.DefaultTransport.(*http.Transport).Clone()
	tr.TLSClientConfig = &tls.Config{InsecureSkipVerify: !verifyTLS} //nolint:gosec // atas pilihan admin per controller
	// Controller ada di LAN: sambung langsung, jangan lewat proxy HTTP(S) dari variabel lingkungan
	tr.Proxy = nil
	if site == "" {
		site = "default"
	}
	return &Client{Base: strings.TrimRight(base, "/"), Site: site, User: user, Pass: pass,
		HTTP: &http.Client{Timeout: timeout, Jar: jar, Transport: tr,
			CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}}
}

func (c *Client) do(ctx context.Context, method, path string, body any) (*http.Response, []byte, error) {
	var rd io.Reader
	if body != nil {
		b, _ := json.Marshal(body)
		rd = bytes.NewReader(b)
	}
	req, err := http.NewRequestWithContext(ctx, method, c.Base+path, rd)
	if err != nil {
		return nil, nil, err
	}
	req.Header.Set("Accept", "application/json")
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	if c.csrf != "" {
		req.Header.Set("X-Csrf-Token", c.csrf)
	}
	resp, err := c.HTTP.Do(req)
	if err != nil {
		return nil, nil, err
	}
	defer resp.Body.Close()
	data, err := io.ReadAll(io.LimitReader(resp.Body, 32<<20))
	return resp, data, err
}

func (c *Client) detect(ctx context.Context) error {
	resp, body, err := c.do(ctx, http.MethodGet, "/", nil)
	if err != nil {
		return err
	}
	c.UnifiOS = resp.StatusCode == http.StatusOK && !standaloneMarker.Match(body)
	c.detected = true
	return nil
}

// Login masuk ke controller (mendeteksi jenisnya lebih dulu).
func (c *Client) Login(ctx context.Context) error {
	c.loggedIn, c.csrf = false, ""
	if !c.detected {
		if err := c.detect(ctx); err != nil {
			return err
		}
	}
	path := "/api/login"
	if c.UnifiOS {
		path = "/api/auth/login"
	}
	resp, body, err := c.do(ctx, http.MethodPost, path, map[string]any{"username": c.User, "password": c.Pass})
	if err != nil {
		return err
	}
	switch {
	case resp.StatusCode == 499:
		return fmt.Errorf("%w: akun memakai MFA, pakai akun lokal tanpa MFA", ErrAuth)
	case resp.StatusCode == http.StatusTooManyRequests:
		return errors.New("controller membatasi percobaan login, coba lagi beberapa menit lagi")
	case resp.StatusCode == http.StatusBadRequest || resp.StatusCode == http.StatusUnauthorized || resp.StatusCode == http.StatusForbidden:
		return fmt.Errorf("%w (HTTP %d%s)", ErrAuth, resp.StatusCode, metaMsg(body))
	case resp.StatusCode == http.StatusNotFound:
		c.detected = false // jenis controller mungkin berubah (mis. pindah ke UniFi OS); deteksi ulang lain kali
		return fmt.Errorf("alamat login tidak ditemukan (HTTP 404), cek URL controller")
	case resp.StatusCode >= 300:
		return fmt.Errorf("login gagal: HTTP %d%s", resp.StatusCode, metaMsg(body))
	}
	if t := resp.Header.Get("X-Csrf-Token"); t != "" {
		c.csrf = t
	}
	c.loggedIn = true
	return nil
}

func metaMsg(body []byte) string {
	var env struct {
		Meta struct {
			Msg string `json:"msg"`
		} `json:"meta"`
	}
	if json.Unmarshal(body, &env) == nil && env.Meta.Msg != "" {
		return ", " + env.Meta.Msg
	}
	return ""
}

func (c *Client) apiPath(p string) string {
	if c.UnifiOS {
		return "/proxy/network" + p
	}
	return p
}

// Devices membaca semua perangkat di site. Login otomatis, dan sekali login ulang bila sesi habis.
func (c *Client) Devices(ctx context.Context) ([]Device, error) {
	var data []Device
	if err := c.get(ctx, "stat/device", &data); err != nil {
		return nil, err
	}
	for i := range data {
		data[i].MAC = strings.ToLower(data[i].MAC)
	}
	return data, nil
}

// Health membaca status subsystem site (WAN, LAN, WLAN, WWW, VPN).
func (c *Client) Health(ctx context.Context) ([]Subsystem, error) {
	var data []Subsystem
	if err := c.get(ctx, "stat/health", &data); err != nil {
		return nil, err
	}
	out := data[:0]
	for _, s := range data {
		s.Subsystem, s.Status = strings.ToLower(strings.TrimSpace(s.Subsystem)), strings.ToLower(strings.TrimSpace(s.Status))
		if s.Subsystem != "" {
			out = append(out, s)
		}
	}
	return out, nil
}

// get membaca /api/s/<site>/<rel> dan mengisi data dari amplop {"meta","data"}.
func (c *Client) get(ctx context.Context, rel string, data any) error {
	if !c.loggedIn {
		if err := c.Login(ctx); err != nil {
			return err
		}
	}
	path := c.apiPath("/api/s/" + url.PathEscape(c.Site) + "/" + rel)
	resp, body, err := c.do(ctx, http.MethodGet, path, nil)
	if err != nil {
		return err
	}
	if resp.StatusCode == http.StatusUnauthorized || resp.StatusCode == http.StatusForbidden {
		if err := c.Login(ctx); err != nil {
			return err
		}
		if resp, body, err = c.do(ctx, http.MethodGet, path, nil); err != nil {
			return err
		}
	}
	var env struct {
		Meta struct {
			RC  string `json:"rc"`
			Msg string `json:"msg"`
		} `json:"meta"`
		Data json.RawMessage `json:"data"`
	}
	if err := json.Unmarshal(body, &env); err != nil {
		if resp.StatusCode >= 300 {
			return fmt.Errorf("HTTP %d dari controller", resp.StatusCode)
		}
		return fmt.Errorf("jawaban controller bukan JSON: %w", err)
	}
	if env.Meta.RC == "error" || resp.StatusCode >= 300 {
		if env.Meta.Msg == "api.err.NoSiteContext" || resp.StatusCode == http.StatusNotFound {
			return fmt.Errorf("site %q tidak ada di controller", c.Site)
		}
		if env.Meta.Msg == "api.err.LoginRequired" {
			c.loggedIn = false
		}
		return fmt.Errorf("controller menjawab galat: HTTP %d %s", resp.StatusCode, env.Meta.Msg)
	}
	if len(env.Data) == 0 || string(env.Data) == "null" {
		return nil
	}
	if err := json.Unmarshal(env.Data, data); err != nil {
		return fmt.Errorf("data controller tidak terbaca: %w", err)
	}
	return nil
}

// StateLabel nama status perangkat (kode dari controller).
func StateLabel(s int) string {
	switch s {
	case 0:
		return "terputus"
	case 1:
		return "tersambung"
	case 2:
		return "menunggu adopsi"
	case 3:
		return "firmware tidak cocok"
	case 4:
		return "sedang upgrade"
	case 5:
		return "provisioning"
	case 6:
		return "heartbeat terlewat"
	case 7:
		return "sedang diadopsi"
	case 8:
		return "sedang dihapus"
	case 9:
		return "galat inform"
	case 10:
		return "adopsi gagal"
	case 11:
		return "terisolasi"
	}
	return fmt.Sprintf("status %d", s)
}

// Offline: status yang berarti perangkat tidak melapor ke controller.
func Offline(s int) bool {
	return s == 0 || s == 6 || s == 9 || s == 11
}
