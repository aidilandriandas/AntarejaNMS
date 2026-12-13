package nvr

import (
	"context"
	"errors"
	"fmt"
	"log/slog"
	"net"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"

	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
)

// Runner membaca semua NVR yang diaktifkan (hanya NVR yang dipantau collector pusat).
type Runner struct {
	DB      *pgxpool.Pool
	Box     *secret.Box
	Log     *slog.Logger
	Timeout time.Duration // per NVR; bawaan 20 detik

	run sync.Mutex
}

type source struct {
	DeviceID         int64
	Name, Host       string
	SiteID           *int64
	Port             int
	HTTPS            bool
	AutoAdd, AddCCTV bool
	ProfileID        *int64
	User, PassEnc    *string
	RTSPPort         int
	PathMain         string
	PathSub          string
}

// Result ringkasan satu kali baca (untuk tombol "Baca sekarang").
type Result struct {
	OK       bool   `json:"ok"`
	Error    string `json:"error,omitempty"`
	Channels int    `json:"channels"`
	Offline  int    `json:"offline"`
	Added    int    `json:"added"`
	CCTV     int    `json:"cctv"`
}

const srcQuery = `SELECT d.id, d.name, d.host, d.site_id, s.http_port, s.https, s.auto_add, s.add_cctv, s.profile_id,
	p.username, p.password_enc, COALESCE(p.rtsp_port, 554), COALESCE(p.path_main, ''), COALESCE(p.path_sub, '')
	FROM nvr_sources s JOIN devices d ON d.id = s.device_id LEFT JOIN camera_profiles p ON p.id = s.profile_id`

func scan(r pgx.Row) (source, error) {
	var k source
	err := r.Scan(&k.DeviceID, &k.Name, &k.Host, &k.SiteID, &k.Port, &k.HTTPS, &k.AutoAdd, &k.AddCCTV, &k.ProfileID,
		&k.User, &k.PassEnc, &k.RTSPPort, &k.PathMain, &k.PathSub)
	return k, err
}

// Run membaca semua NVR aktif satu per satu.
func (r *Runner) Run(ctx context.Context) error {
	r.run.Lock()
	defer r.run.Unlock()
	rows, err := r.DB.Query(ctx, srcQuery+` WHERE s.enabled AND d.enabled AND d.collector_id IS NULL ORDER BY d.id`)
	if err != nil {
		return err
	}
	var list []source
	for rows.Next() {
		k, err := scan(rows)
		if err != nil {
			rows.Close()
			return err
		}
		list = append(list, k)
	}
	rows.Close()
	for _, k := range list {
		if res := r.poll(ctx, k); !res.OK {
			r.Log.Warn("baca kamera NVR gagal", "nvr", k.Name, "galat", res.Error)
		}
	}
	return nil
}

// RunOne membaca satu NVR sekarang.
func (r *Runner) RunOne(ctx context.Context, deviceID int64) (Result, error) {
	r.run.Lock()
	defer r.run.Unlock()
	k, err := scan(r.DB.QueryRow(ctx, srcQuery+` WHERE s.device_id = $1`, deviceID))
	if err != nil {
		return Result{}, err
	}
	return r.poll(ctx, k), nil
}

func (r *Runner) fail(ctx context.Context, k source, msg string) Result {
	if _, e := r.DB.Exec(ctx, `UPDATE nvr_sources SET status = 'error', last_error = $2, last_at = now() WHERE device_id = $1`, k.DeviceID, trim(msg, 300)); e != nil {
		r.Log.Warn("simpan status NVR gagal", "galat", e)
	}
	return Result{Error: msg}
}

func (r *Runner) poll(ctx context.Context, k source) Result {
	if k.ProfileID == nil || k.User == nil || *k.User == "" {
		return r.fail(ctx, k, "pilih profil login yang berisi user dan password NVR")
	}
	pass := ""
	if k.PassEnc != nil && *k.PassEnc != "" {
		p, err := r.Box.Decrypt(*k.PassEnc)
		if err != nil {
			return r.fail(ctx, k, "password profil tidak bisa dibuka (kunci aplikasi berubah?)")
		}
		pass = p
	}
	scheme := "http"
	if k.HTTPS {
		scheme = "https"
	}
	timeout := r.Timeout
	if timeout <= 0 {
		timeout = 20 * time.Second
	}
	c := NewClient(scheme+"://"+net.JoinHostPort(k.Host, strconv.Itoa(k.Port)), *k.User, pass, timeout)
	chans, err := c.Channels(ctx)
	if err != nil {
		return r.fail(ctx, k, friendly(err))
	}
	now := time.Now()
	res := Result{OK: true, Channels: len(chans)}
	seen := make([]int32, 0, len(chans))
	for _, ch := range chans {
		seen = append(seen, int32(ch.ID))
		added, cctv, err := r.save(ctx, k, ch, now)
		if err != nil {
			r.Log.Warn("simpan kamera NVR gagal", "nvr", k.Name, "channel", ch.ID, "galat", err)
			continue
		}
		if added {
			res.Added++
		}
		if cctv {
			res.CCTV++
		}
		if ch.Online != nil && !*ch.Online {
			res.Offline++
		}
	}
	if _, err := r.DB.Exec(ctx, `DELETE FROM nvr_channels WHERE nvr_device_id = $1 AND NOT (channel = ANY($2))`, k.DeviceID, seen); err != nil {
		r.Log.Warn("bersihkan channel NVR gagal", "galat", err)
	}
	if _, err := r.DB.Exec(ctx, `UPDATE nvr_sources SET status = 'ok', last_error = NULL, last_at = $2, channel_count = $3 WHERE device_id = $1`,
		k.DeviceID, now, len(chans)); err != nil {
		r.Log.Warn("simpan status NVR gagal", "galat", err)
	}
	return res
}

func (r *Runner) save(ctx context.Context, k source, ch Channel, now time.Time) (added, cctv bool, err error) {
	var (
		id        int64
		devID     *int64
		camID     *int64
		oldOnline *bool
	)
	err = r.DB.QueryRow(ctx, `SELECT id, device_id, camera_id, online FROM nvr_channels WHERE nvr_device_id = $1 AND channel = $2`,
		k.DeviceID, ch.ID).Scan(&id, &devID, &camID, &oldOnline)
	if err != nil && !errors.Is(err, pgx.ErrNoRows) {
		return false, false, err
	}
	err = nil
	name := ch.Name
	if name == "" {
		name = fmt.Sprintf("%s CH %d", k.Name, ch.ID)
	}
	ip := ch.IP
	if net.ParseIP(ip) == nil || ip == "0.0.0.0" {
		ip = "" // kamera tanpa alamat IP yang jelas (mis. nama host P2P) tidak ditambahkan
	}
	if devID == nil && ip != "" && ip != k.Host {
		var found int64
		e := r.DB.QueryRow(ctx, `SELECT id FROM devices WHERE lower(host) = lower($1) ORDER BY id LIMIT 1`, ip).Scan(&found)
		switch {
		case e == nil:
			devID = &found
		case errors.Is(e, pgx.ErrNoRows) && k.AutoAdd:
			note := fmt.Sprintf("Ditambahkan otomatis dari NVR %s (channel %d).", k.Name, ch.ID)
			if e2 := r.DB.QueryRow(ctx, `INSERT INTO devices (name, host, site_id, category, ping_enabled, notes)
				VALUES ($1, $2, $3, 'cctv', true, $4) RETURNING id`, trim(name, 128), ip, k.SiteID, note).Scan(&found); e2 != nil {
				return false, false, e2
			}
			devID, added = &found, true
		case !errors.Is(e, pgx.ErrNoRows):
			return false, false, e
		}
	}

	// CCTV: live view lewat channel NVR memakai profil login NVR. Dilewati bila kamera sudah punya entri CCTV.
	if camID == nil && k.AddCCTV && k.ProfileID != nil && ch.ID >= 1 && ch.ID <= 256 {
		var existing int64
		q := `SELECT id FROM cameras WHERE (host = $1 AND channel = $2)`
		args := []any{k.Host, ch.ID}
		if devID != nil {
			q += ` OR device_id = $3`
			args = append(args, *devID)
		}
		e := r.DB.QueryRow(ctx, q+` ORDER BY id LIMIT 1`, args...).Scan(&existing)
		switch {
		case e == nil:
			camID = &existing
		case errors.Is(e, pgx.ErrNoRows):
			var nid int64
			if e2 := r.DB.QueryRow(ctx, `INSERT INTO cameras (name, device_id, site_id, host, rtsp_port, channel, path_main, path_sub, profile_id, enabled, sort)
				VALUES ($1, $2, $3, $4, $5, $6, COALESCE(NULLIF($7, ''), '/Streaming/Channels/{ch}01'), COALESCE(NULLIF($8, ''), '/Streaming/Channels/{ch}02'), $9, true,
				COALESCE((SELECT max(sort) FROM cameras), 0) + 1) RETURNING id`,
				trim(name, 128), devID, k.SiteID, k.Host, k.RTSPPort, ch.ID, k.PathMain, k.PathSub, *k.ProfileID).Scan(&nid); e2 != nil {
				return added, false, e2
			}
			camID, cctv = &nid, true
		default:
			return added, false, e
		}
	}

	if id == 0 {
		_, err = r.DB.Exec(ctx, `INSERT INTO nvr_channels (nvr_device_id, channel, name, ip, protocol, model, online, device_id, camera_id, state_since, updated_at)
			VALUES ($1, $2, $3, NULLIF($4, ''), NULLIF($5, ''), NULLIF($6, ''), $7, $8, $9, $10, $10)`,
			k.DeviceID, ch.ID, trim(name, 128), trim(ch.IP, 64), trim(ch.Protocol, 32), trim(ch.Model, 64), ch.Online, devID, camID, now)
	} else {
		_, err = r.DB.Exec(ctx, `UPDATE nvr_channels SET name = $2, ip = NULLIF($3, ''), protocol = NULLIF($4, ''), model = NULLIF($5, ''),
			state_since = CASE WHEN online IS DISTINCT FROM $6 THEN $9 ELSE state_since END, online = $6, device_id = $7, camera_id = $8, updated_at = $9 WHERE id = $1`,
			id, trim(name, 128), trim(ch.IP, 64), trim(ch.Protocol, 32), trim(ch.Model, 64), ch.Online, devID, camID, now)
	}
	if err != nil {
		return added, cctv, err
	}

	// Kejadian hanya saat status berpindah (bukan di pembacaan pertama), dicatat di kamera bila terdaftar
	if oldOnline != nil && ch.Online != nil && *oldOnline != *ch.Online {
		target := k.DeviceID
		if devID != nil {
			target = *devID
		}
		kind, msg := "nvr_up", fmt.Sprintf("%s kembali tersambung ke NVR %s (channel %d)", name, k.Name, ch.ID)
		if !*ch.Online {
			kind, msg = "nvr_down", fmt.Sprintf("%s terputus dari NVR %s (channel %d)", name, k.Name, ch.ID)
		}
		if _, e := r.DB.Exec(ctx, `INSERT INTO events (device_id, kind, message, at) VALUES ($1, $2, $3, $4)`, target, kind, trim(msg, 500), now); e != nil {
			r.Log.Warn("catat kejadian NVR gagal", "galat", e)
		}
	}
	return added, cctv, nil
}

func friendly(err error) string {
	m := err.Error()
	switch {
	case errors.Is(err, ErrAuth):
		return m + ". Cek user dan password di profil login yang dipilih."
	case errors.Is(err, ErrUnsupported):
		return m + " (bukan NVR Hikvision, atau firmware tidak membuka ISAPI)."
	case strings.Contains(m, "server gave HTTP response to HTTPS client"):
		return "NVR menjawab HTTP biasa. Matikan pilihan HTTPS."
	case strings.Contains(m, "malformed HTTP response") || strings.Contains(m, "first record does not look like a TLS handshake"):
		return "port ini bukan port web NVR, atau NVR memakai HTTPS. Cek port HTTP dan pilihan HTTPS."
	case strings.Contains(m, "connection refused"):
		return "port web NVR menolak koneksi. Cek port HTTP NVR (bawaan 80)."
	case strings.Contains(m, "deadline") || strings.Contains(m, "timeout") || strings.Contains(m, "i/o"):
		return "NVR tidak menjawab (cek alamat, firewall, dan jaringan)."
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
