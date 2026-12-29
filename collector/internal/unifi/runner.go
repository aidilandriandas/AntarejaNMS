package unifi

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log/slog"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"

	"github.com/aidilandriandas/antarejanms/collector/internal/metrics"
	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
)

// Runner membaca semua controller aktif. Sesi login disimpan per controller supaya tidak login tiap menit.
type Runner struct {
	DB      *pgxpool.Pool
	Box     *secret.Box
	Log     *slog.Logger
	Writer  metrics.Writer
	Timeout time.Duration // per controller; bawaan 30 detik

	run     sync.Mutex // satu pembacaan pada satu waktu (terjadwal atau "Uji sekarang")
	mu      sync.Mutex
	clients map[int64]*cached
}

type cached struct {
	key string
	c   *Client
}

type controller struct {
	ID                    int64
	Name, URL, Site, User string
	PassEnc               *string
	VerifyTLS, AutoAdd    bool
	SiteID                *int64
	SNMPEnc               *string // community SNMP v2c terenkripsi untuk perangkat yang ditambahkan otomatis
}

// Result ringkasan satu kali baca controller (untuk tombol "Uji sekarang").
type Result struct {
	OK      bool   `json:"ok"`
	Error   string `json:"error,omitempty"`
	Devices int    `json:"devices"`
	Offline int    `json:"offline"`
	Added   int    `json:"added"`
	UnifiOS bool   `json:"unifi_os"`
}

const ctlCols = `id, name, url, site, username, password_enc, verify_tls, auto_add, site_id, snmp_community_enc`

func scanCtl(r pgx.Row) (controller, error) {
	var k controller
	err := r.Scan(&k.ID, &k.Name, &k.URL, &k.Site, &k.User, &k.PassEnc, &k.VerifyTLS, &k.AutoAdd, &k.SiteID, &k.SNMPEnc)
	return k, err
}

// Run membaca semua controller aktif satu per satu.
func (r *Runner) Run(ctx context.Context) error {
	r.run.Lock()
	defer r.run.Unlock()
	rows, err := r.DB.Query(ctx, `SELECT `+ctlCols+` FROM unifi_controllers WHERE enabled ORDER BY id`)
	if err != nil {
		return err
	}
	var list []controller
	for rows.Next() {
		k, err := scanCtl(rows)
		if err != nil {
			rows.Close()
			return err
		}
		list = append(list, k)
	}
	rows.Close()
	for _, k := range list {
		res := r.poll(ctx, k)
		if !res.OK {
			r.Log.Warn("baca UniFi Controller gagal", "controller", k.Name, "galat", res.Error)
		}
	}
	return nil
}

// RunOne membaca satu controller sekarang dengan sesi baru (dipakai setelah setelan diubah).
func (r *Runner) RunOne(ctx context.Context, id int64) (Result, error) {
	r.run.Lock()
	defer r.run.Unlock()
	k, err := scanCtl(r.DB.QueryRow(ctx, `SELECT `+ctlCols+` FROM unifi_controllers WHERE id = $1`, id))
	if err != nil {
		return Result{}, err
	}
	r.mu.Lock()
	delete(r.clients, id)
	r.mu.Unlock()
	return r.poll(ctx, k), nil
}

func (r *Runner) client(k controller) (*Client, error) {
	pass := ""
	if k.PassEnc != nil && *k.PassEnc != "" {
		p, err := r.Box.Decrypt(*k.PassEnc)
		if err != nil {
			return nil, errors.New("password controller tidak bisa dibuka (kunci aplikasi berubah?)")
		}
		pass = p
	}
	key := strings.Join([]string{k.URL, k.Site, k.User, pass, strconv.FormatBool(k.VerifyTLS)}, "\x00")
	r.mu.Lock()
	defer r.mu.Unlock()
	if r.clients == nil {
		r.clients = map[int64]*cached{}
	}
	if c, ok := r.clients[k.ID]; ok && c.key == key {
		return c.c, nil
	}
	timeout := r.Timeout
	if timeout <= 0 {
		timeout = 30 * time.Second
	}
	c := NewClient(k.URL, k.Site, k.User, pass, k.VerifyTLS, timeout)
	r.clients[k.ID] = &cached{key: key, c: c}
	return c, nil
}

func (r *Runner) poll(ctx context.Context, k controller) Result {
	now := time.Now()
	c, err := r.client(k)
	var devs []Device
	if err == nil {
		devs, err = c.Devices(ctx)
	}
	if err != nil {
		msg := friendly(err)
		if _, e := r.DB.Exec(ctx, `UPDATE unifi_controllers SET status = 'error', last_error = $2, last_at = $3 WHERE id = $1`, k.ID, trim(msg, 300), now); e != nil {
			r.Log.Warn("simpan status controller gagal", "galat", e)
		}
		return Result{Error: msg}
	}

	res := Result{OK: true, Devices: len(devs), UnifiOS: c.UnifiOS}
	var batch metrics.Batch
	seen := make([]string, 0, len(devs))
	for _, d := range devs {
		if d.MAC == "" {
			continue
		}
		seen = append(seen, d.MAC)
		added, err := r.save(ctx, k, d, now, &batch)
		if err != nil {
			r.Log.Warn("simpan perangkat UniFi gagal", "mac", d.MAC, "galat", err)
			continue
		}
		if added {
			res.Added++
		}
		if d.Adopted && !d.Disabled && Offline(d.State) {
			res.Offline++
		}
	}
	// Perangkat yang sudah tidak ada di controller (dihapus/di-forget) ikut dihapus dari daftar
	if _, err := r.DB.Exec(ctx, `DELETE FROM unifi_devices WHERE controller_id = $1 AND NOT (mac = ANY($2))`, k.ID, seen); err != nil {
		r.Log.Warn("bersihkan perangkat UniFi gagal", "galat", err)
	}
	if _, err := r.DB.Exec(ctx, `UPDATE unifi_controllers SET status = 'ok', last_error = NULL, last_at = $2, unifi_os = $3, device_count = $4 WHERE id = $1`,
		k.ID, now, c.UnifiOS, len(seen)); err != nil {
		r.Log.Warn("simpan status controller gagal", "galat", err)
	}
	// Kesehatan site: gagal dibaca tidak menggagalkan pembacaan perangkat; disimpan NULL supaya problem-nya tidak
	// dianggap pulih hanya karena datanya hilang.
	var health any
	if hs, err := c.Health(ctx); err != nil {
		r.Log.Warn("baca kesehatan site UniFi gagal", "controller", k.Name, "galat", err)
	} else {
		b, _ := json.Marshal(hs)
		health = string(b)
	}
	if _, err := r.DB.Exec(ctx, `UPDATE unifi_controllers SET health = $2::jsonb, health_at = CASE WHEN $2::jsonb IS NULL THEN health_at ELSE $3 END WHERE id = $1`,
		k.ID, health, now); err != nil {
		r.Log.Warn("simpan kesehatan site UniFi gagal", "galat", err)
	}
	// Sinyal klien per AP untuk perkiraan radius coverage di peta; gagal dibaca tidak menggagalkan pembacaan
	if sta, err := c.Stations(ctx); err != nil {
		r.Log.Warn("baca klien UniFi gagal", "controller", k.Name, "galat", err)
	} else if err := r.saveSignals(ctx, k.ID, SummarizeSignals(sta), now); err != nil {
		r.Log.Warn("simpan sinyal klien UniFi gagal", "galat", err)
	}
	if err := r.Writer.Write(ctx, &batch); err != nil {
		r.Log.Warn("metrik UniFi tidak terkirim", "galat", err)
	}
	return res
}

// Category kategori ANTAREJA untuk jenis perangkat UniFi.
func Category(t string) string {
	switch t {
	case "uap", "ubb":
		return "wireless"
	case "usw":
		return "access"
	case "ugw", "udm", "uxg", "ucg":
		return "firewall"
	}
	return "other"
}

func (r *Runner) save(ctx context.Context, k controller, d Device, now time.Time, batch *metrics.Batch) (bool, error) {
	var (
		id       int64
		devID    *int64
		oldState *int16
	)
	err := r.DB.QueryRow(ctx, `SELECT id, device_id, state FROM unifi_devices WHERE controller_id = $1 AND mac = $2`, k.ID, d.MAC).Scan(&id, &devID, &oldState)
	if err != nil && !errors.Is(err, pgx.ErrNoRows) {
		return false, err
	}
	ip := strings.TrimSpace(d.IP)
	name := strings.TrimSpace(d.Name)
	if name == "" {
		name = strings.TrimSpace(d.Model + " " + d.MAC)
	}
	added := false
	if devID == nil && ip != "" {
		var found int64
		e := r.DB.QueryRow(ctx, `SELECT id FROM devices WHERE lower(host) = lower($1) ORDER BY id LIMIT 1`, ip).Scan(&found)
		switch {
		case e == nil:
			devID = &found
		case errors.Is(e, pgx.ErrNoRows) && k.AutoAdd && d.Adopted:
			note := fmt.Sprintf("Ditambahkan otomatis dari UniFi Controller %s (MAC %s, model %s).", k.Name, d.MAC, d.Model)
			// Community disalin apa adanya (sudah terenkripsi dengan kunci yang sama dengan kolom perangkat)
			snmp := k.SNMPEnc != nil && *k.SNMPEnc != ""
			if e2 := r.DB.QueryRow(ctx, `INSERT INTO devices (name, host, site_id, category, ping_enabled, snmp_enabled, snmp_version, snmp_community_enc, notes)
				VALUES ($1, $2, $3, $4, true, $5, '2c', $6, $7) RETURNING id`, trim(name, 128), ip, k.SiteID, Category(d.Type), snmp, k.SNMPEnc, note).Scan(&found); e2 != nil {
				return false, e2
			}
			devID, added = &found, true
		case !errors.Is(e, pgx.ErrNoRows):
			return false, e
		}
	}

	var lastSeen *time.Time
	if d.LastSeen > 0 {
		t := time.Unix(d.LastSeen, 0)
		lastSeen = &t
	}
	var temp *float32
	if d.Temperature != nil {
		v := float32(*d.Temperature)
		temp = &v
	}
	var sat *int16
	if d.Satisfaction != nil && *d.Satisfaction >= 0 && *d.Satisfaction <= 100 {
		v := int16(*d.Satisfaction)
		sat = &v
	}
	state := int16(d.State)
	if id == 0 {
		_, err = r.DB.Exec(ctx, `INSERT INTO unifi_devices (controller_id, mac, device_id, name, model, type, ip, version, state, adopted, disabled,
			uptime_s, clients, satisfaction, temperature, last_seen, upgradable, upgrade_to, state_since, updated_at)
			VALUES ($1, $2, $3, $4, $5, $6, NULLIF($7, ''), $8, $9, $10, $11, $12, $13, $14, $15, $16, $18, NULLIF($19, ''), $17, $17)`,
			k.ID, d.MAC, devID, trim(name, 128), trim(d.Model, 64), trim(d.Type, 8), ip, trim(d.Version, 64), state, d.Adopted, d.Disabled,
			d.Uptime, d.NumSta, sat, temp, lastSeen, now, d.Upgradable, trim(d.UpgradeTo, 64))
	} else {
		_, err = r.DB.Exec(ctx, `UPDATE unifi_devices SET device_id = $2, name = $3, model = $4, type = $5, ip = NULLIF($6, ''), version = $7,
			state_since = CASE WHEN state IS DISTINCT FROM $8 THEN $16 ELSE state_since END, state = $8, adopted = $9, disabled = $10,
			uptime_s = $11, clients = $12, satisfaction = $13, temperature = $14, last_seen = $15, updated_at = $16,
			upgradable = $17, upgrade_to = NULLIF($18, '') WHERE id = $1`,
			id, devID, trim(name, 128), trim(d.Model, 64), trim(d.Type, 8), ip, trim(d.Version, 64), state, d.Adopted, d.Disabled,
			d.Uptime, d.NumSta, sat, temp, lastSeen, now, d.Upgradable, trim(d.UpgradeTo, 64))
	}
	if err != nil {
		return added, err
	}

	if devID != nil {
		l := map[string]string{"device_id": strconv.FormatInt(*devID, 10)}
		up := 1.0
		if Offline(d.State) {
			up = 0
		}
		batch.Add("antareja_unifi_up", l, up, now)
		if d.NumSta != nil {
			batch.Add("antareja_unifi_clients", l, float64(*d.NumSta), now)
		}
		// Kejadian hanya saat berpindah antara tersambung dan tidak (bukan di putaran pertama)
		if oldState != nil && d.Adopted && !d.Disabled && Offline(int(*oldState)) != Offline(d.State) {
			kind, msg := "unifi_up", fmt.Sprintf("%s kembali tersambung ke UniFi Controller %s", name, k.Name)
			if Offline(d.State) {
				kind, msg = "unifi_down", fmt.Sprintf("%s %s di UniFi Controller %s", name, StateLabel(d.State), k.Name)
			}
			if _, e := r.DB.Exec(ctx, `INSERT INTO events (device_id, kind, message, at) VALUES ($1, $2, $3, $4)`, *devID, kind, trim(msg, 500), now); e != nil {
				r.Log.Warn("catat kejadian UniFi gagal", "galat", e)
			}
		}
	}
	return added, nil
}

func friendly(err error) string {
	m := err.Error()
	switch {
	case errors.Is(err, ErrAuth):
		return m + ". Cek username dan password akun ANTAREJA di controller."
	case strings.Contains(m, "certificate") || strings.Contains(m, "x509"):
		return "sertifikat HTTPS controller tidak dipercaya. Matikan pilihan verifikasi sertifikat atau pasang sertifikat yang sah."
	case strings.Contains(m, "server gave HTTP response to HTTPS client"):
		return "controller menjawab HTTP biasa. Ganti URL ke http:// atau pakai port HTTPS-nya."
	case strings.Contains(m, "connection refused"):
		return "port controller menolak koneksi. Cek URL dan port (software biasa: 8443, UniFi OS: 443)."
	case strings.Contains(m, "no such host"):
		return "nama host controller tidak dikenal."
	case strings.Contains(m, "deadline") || strings.Contains(m, "timeout") || strings.Contains(m, "i/o"):
		return "controller tidak menjawab (cek alamat, firewall, dan jaringan)."
	}
	return m
}

func trim(s string, n int) string {
	if len(s) <= n {
		return s
	}
	r := []rune(s)
	for len(string(r)) > n {
		r = r[:len(r)-1]
	}
	return string(r)
}
