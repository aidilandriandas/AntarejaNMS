package ipmap

import (
	"context"
	"crypto/sha256"
	"crypto/tls"
	"encoding/hex"
	"errors"
	"fmt"
	"io"
	"log/slog"
	"net"
	"net/http"
	"strconv"
	"strings"
	"sync"
	"time"

	"github.com/aidilandriandas/antarejanms/collector/internal/configbak"
	"github.com/aidilandriandas/antarejanms/collector/internal/secret"
	"github.com/jackc/pgx/v5/pgxpool"
)

// Runner membaca router yang diaktifkan untuk mapping IP: tiap Every (bawaan 15 menit) atau saat diminta dari web.
type Runner struct {
	DB      *pgxpool.Pool
	Box     *secret.Box
	Log     *slog.Logger
	Every   time.Duration
	Timeout time.Duration
	run     sync.Mutex
}

type target struct {
	ID                 int64
	Name, Host, Kind   string
	User               string
	SSHPort, HTTPSPort int
	PassEnc, HostKey   *string
	TokenEnc, TLSPrint *string
}

// ErrCertChanged sertifikat HTTPS FortiGate berbeda dari yang tercatat.
var ErrCertChanged = errors.New("sertifikat HTTPS FortiGate berubah sejak pembacaan sebelumnya: perangkat diganti, sertifikat diperbarui, atau koneksi disadap. Periksa lalu reset sidik sertifikat dari web")

func (r *Runner) Run(ctx context.Context) error {
	r.run.Lock()
	defer r.run.Unlock()
	every := r.Every
	if every <= 0 {
		every = 15 * time.Minute
	}
	rows, err := r.DB.Query(ctx, `SELECT id, name, host, COALESCE(ipmap_kind, ''), COALESCE(ssh_user, ''), COALESCE(ssh_port, 22), COALESCE(ipmap_port, 443),
			ssh_password_enc, ssh_hostkey, ipmap_token_enc, ipmap_tls_fp
		FROM devices WHERE enabled AND ipmap_enabled AND ipmap_kind IS NOT NULL
		  AND (ipmap_requested OR ipmap_at IS NULL OR ipmap_at < now() - make_interval(secs => $1))
		ORDER BY ipmap_requested DESC, ipmap_at NULLS FIRST LIMIT 50`, every.Seconds())
	if err != nil {
		return err
	}
	var list []target
	for rows.Next() {
		var t target
		if err := rows.Scan(&t.ID, &t.Name, &t.Host, &t.Kind, &t.User, &t.SSHPort, &t.HTTPSPort, &t.PassEnc, &t.HostKey, &t.TokenEnc, &t.TLSPrint); err != nil {
			rows.Close()
			return err
		}
		list = append(list, t)
	}
	rows.Close()
	for _, t := range list {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		r.one(ctx, t)
	}
	return nil
}

func (r *Runner) timeout() time.Duration {
	if r.Timeout > 0 {
		return r.Timeout
	}
	return 20 * time.Second
}

func (r *Runner) one(ctx context.Context, t target) {
	entries, queues, nets, fp, err := r.read(ctx, t)
	if err != nil {
		r.Log.Warn("mapping IP: baca router gagal", "perangkat", t.Name, "galat", err)
		msg := err.Error()
		if len(msg) > 250 {
			msg = msg[:250]
		}
		_, _ = r.DB.Exec(ctx, `UPDATE devices SET ipmap_at = now(), ipmap_ok = false, ipmap_error = $2, ipmap_requested = false WHERE id = $1`, t.ID, msg)
		return
	}
	n, err := Save(ctx, r.DB, t.ID, t.Name, entries)
	if err != nil {
		r.Log.Warn("mapping IP: simpan gagal", "perangkat", t.Name, "galat", err)
		return
	}
	if queues != nil {
		if err := SaveQueues(ctx, r.DB, t.ID, *queues); err != nil {
			r.Log.Warn("mapping IP: simpan queue gagal", "perangkat", t.Name, "galat", err)
		}
	}
	if nets != nil {
		if err := SaveNetworks(ctx, r.DB, t.ID, *nets); err != nil {
			r.Log.Warn("mapping IP: simpan subnet gagal", "perangkat", t.Name, "galat", err)
		}
	}
	_, _ = r.DB.Exec(ctx, `UPDATE devices SET ipmap_at = now(), ipmap_ok = true, ipmap_error = NULL, ipmap_count = $2, ipmap_requested = false,
		ipmap_tls_fp = CASE WHEN ipmap_kind = 'fortigate' THEN COALESCE(ipmap_tls_fp, NULLIF($3, '')) ELSE ipmap_tls_fp END,
		ssh_hostkey = CASE WHEN ipmap_kind = 'mikrotik' THEN COALESCE(ssh_hostkey, NULLIF($3, '')) ELSE ssh_hostkey END WHERE id = $1`, t.ID, n, fp)
}

func (r *Runner) read(ctx context.Context, t target) ([]Entry, *[]Queue, *[]Network, string, error) {
	switch t.Kind {
	case "mikrotik":
		if t.User == "" || t.PassEnc == nil || *t.PassEnc == "" {
			return nil, nil, nil, "", errors.New("login SSH belum diisi di form perangkat (bagian Backup konfigurasi)")
		}
		pass, err := r.Box.Decrypt(*t.PassEnc)
		if err != nil {
			return nil, nil, nil, "", errors.New("password SSH tidak bisa dibuka (kunci aplikasi berubah?)")
		}
		known := ""
		if t.HostKey != nil {
			known = *t.HostKey
		}
		outs, hk, err := configbak.Run(ctx, t.Host, t.SSHPort, t.User, pass, known, r.timeout(), append([]string{QueueCommand, AddressCommand, VlanCommand}, MikroTikCommands...))
		if err != nil {
			return nil, nil, nil, hk, err
		}
		var res []Entry
		res = append(res, ParseMikroTik("dhcp", outs[3])...)
		res = append(res, ParseMikroTik("arp", outs[4])...)
		qs := ParseQueues(outs[0])
		ns := ParseAddresses(outs[1], ParseVlans(outs[2]))
		return res, &qs, &ns, hk, nil
	case "fortigate":
		if t.TokenEnc == nil || *t.TokenEnc == "" {
			return nil, nil, nil, "", errors.New("token REST API FortiGate belum diisi di form perangkat")
		}
		tok, err := r.Box.Decrypt(*t.TokenEnc)
		if err != nil {
			return nil, nil, nil, "", errors.New("token FortiGate tidak bisa dibuka (kunci aplikasi berubah?)")
		}
		known := ""
		if t.TLSPrint != nil {
			known = *t.TLSPrint
		}
		c := NewForti(t.Host, t.HTTPSPort, tok, known, r.timeout())
		dhcp, err := c.get(ctx, "/api/v2/monitor/system/dhcp")
		if err != nil {
			return nil, nil, nil, c.Seen, err
		}
		res, err := ParseFortiDHCP(dhcp)
		if err != nil {
			return nil, nil, nil, c.Seen, fmt.Errorf("jawaban DHCP FortiGate tidak bisa dibaca: %w", err)
		}
		if arp, err := c.get(ctx, "/api/v2/monitor/network/arp"); err == nil {
			if a, err := ParseFortiARP(arp); err == nil {
				res = append(res, a...)
			}
		} else if !errors.Is(err, errNotFound) {
			return nil, nil, nil, c.Seen, err
		}
		var nets *[]Network
		if b, err := c.get(ctx, "/api/v2/cmdb/system/interface"); err == nil {
			if ns, err := ParseFortiInterfaces(b); err == nil {
				nets = &ns
			}
		}
		return res, nil, nets, c.Seen, nil
	}
	return nil, nil, nil, "", fmt.Errorf("jenis %q tidak didukung", t.Kind)
}

// Forti klien REST FortiGate dengan sidik sertifikat yang dipercaya saat pertama terhubung (sertifikat FortiGate
// biasanya buatan sendiri, jadi tidak bisa diperiksa lewat CA).
type Forti struct {
	base, token, known string
	Seen               string
	hc                 *http.Client
}

var errNotFound = errors.New("tidak ditemukan")

func NewForti(host string, port int, token, known string, timeout time.Duration) *Forti {
	if port <= 0 {
		port = 443
	}
	f := &Forti{base: "https://" + net.JoinHostPort(host, strconv.Itoa(port)), token: token, known: known}
	tr := &http.Transport{TLSClientConfig: &tls.Config{
		InsecureSkipVerify: true, // diganti pemeriksaan sidik sertifikat di VerifyConnection
		VerifyConnection: func(cs tls.ConnectionState) error {
			if len(cs.PeerCertificates) == 0 {
				return errors.New("FortiGate tidak mengirim sertifikat")
			}
			sum := sha256.Sum256(cs.PeerCertificates[0].Raw)
			f.Seen = "SHA256:" + hex.EncodeToString(sum[:])
			if f.known != "" && f.known != f.Seen {
				return ErrCertChanged
			}
			return nil
		},
	}, Proxy: nil, TLSHandshakeTimeout: timeout}
	f.hc = &http.Client{Timeout: timeout, Transport: tr, CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	return f
}

func (f *Forti) get(ctx context.Context, path string) ([]byte, error) {
	req, err := http.NewRequestWithContext(ctx, http.MethodGet, f.base+path, nil)
	if err != nil {
		return nil, err
	}
	req.Header.Set("Authorization", "Bearer "+f.token)
	req.Header.Set("Accept", "application/json")
	res, err := f.hc.Do(req)
	if err != nil {
		if strings.Contains(err.Error(), ErrCertChanged.Error()) {
			return nil, ErrCertChanged
		}
		return nil, fmt.Errorf("tidak bisa terhubung ke HTTPS FortiGate: %w", err)
	}
	defer res.Body.Close()
	body, err := io.ReadAll(io.LimitReader(res.Body, 32<<20))
	if err != nil {
		return nil, err
	}
	switch {
	case res.StatusCode == http.StatusUnauthorized || res.StatusCode == http.StatusForbidden:
		return nil, errors.New("token FortiGate ditolak: periksa token, profil admin (izin baca), dan Trusted Hosts yang mengizinkan IP server ANTAREJA")
	case res.StatusCode == http.StatusNotFound:
		return nil, errNotFound
	case res.StatusCode != http.StatusOK:
		return nil, fmt.Errorf("FortiGate menjawab HTTP %d untuk %s", res.StatusCode, path)
	}
	return body, nil
}

// Save menyimpan hasil baca satu router lalu mengisi catatan IP otomatis ('auto') untuk IP yang punya nama.
// Catatan manual, dari Excel, dan dari daftar perangkat tidak pernah ditimpa.
func Save(ctx context.Context, db *pgxpool.Pool, reporter int64, reporterName string, entries []Entry) (int, error) {
	tx, err := db.Begin(ctx)
	if err != nil {
		return 0, err
	}
	defer tx.Rollback(ctx) //nolint:errcheck
	seen := map[string]bool{}
	n := 0
	for _, e := range entries {
		k := e.Kind + "/" + e.IP
		if seen[k] {
			continue
		}
		seen[k] = true
		n++
		if _, err := tx.Exec(ctx, `INSERT INTO ip_seen (reporter_id, ip, kind, mac, hostname, comment, iface, static, status)
			VALUES ($1, $2::inet, $3, NULLIF($4, ''), NULLIF(left($5, 128), ''), NULLIF(left($6, 255), ''), NULLIF(left($7, 64), ''), $8, NULLIF(left($9, 32), ''))
			ON CONFLICT (reporter_id, ip, kind) DO UPDATE SET mac = EXCLUDED.mac, hostname = EXCLUDED.hostname, comment = EXCLUDED.comment,
				iface = EXCLUDED.iface, static = EXCLUDED.static, status = EXCLUDED.status, last_seen = now()`,
			reporter, e.IP, e.Kind, e.MAC, e.Hostname, e.Comment, e.Iface, e.Static, e.Status); err != nil {
			return 0, err
		}
		name := e.Name()
		if name == "" {
			continue
		}
		src := "DHCP"
		if e.Kind == "arp" {
			src = "ARP"
		}
		note := fmt.Sprintf("Otomatis dari %s %s", src, reporterName)
		if _, err := tx.Exec(ctx, `INSERT INTO ip_records (ip, name, kind, mac, note, source) VALUES ($1::inet, left($2, 128), 'lain', NULLIF($3, ''), left($4, 255), 'auto')
			ON CONFLICT (ip) DO UPDATE SET name = EXCLUDED.name, mac = COALESCE(EXCLUDED.mac, ip_records.mac), note = EXCLUDED.note, updated_at = now()
			WHERE ip_records.source = 'auto'`, e.IP, name, e.MAC, note); err != nil {
			return 0, err
		}
	}
	// Entri yang tidak terlihat lagi selama 7 hari dibuang
	if _, err := tx.Exec(ctx, `DELETE FROM ip_seen WHERE reporter_id = $1 AND last_seen < now() - interval '7 days'`, reporter); err != nil {
		return 0, err
	}
	return n, tx.Commit(ctx)
}
