package unifi

import (
	"context"
	"sort"
	"strings"
	"time"
)

// Station satu klien dari stat/sta. Hanya field yang dipakai untuk perkiraan coverage; semuanya opsional karena
// API ini tidak didokumentasikan resmi dan isinya bisa berbeda antarversi controller.
type Station struct {
	MAC     string `json:"mac"`
	APMAC   string `json:"ap_mac"`
	IsWired bool   `json:"is_wired"`
	Signal  *int   `json:"signal"` // dBm, negatif
}

// Stations membaca klien yang sedang tersambung di site.
func (c *Client) Stations(ctx context.Context) ([]Station, error) {
	var data []Station
	if err := c.get(ctx, "stat/sta", &data); err != nil {
		return nil, err
	}
	return data, nil
}

// APSignal ringkasan sinyal klien satu AP pada satu pembacaan.
type APSignal struct {
	APMAC   string
	Clients int
	Weak    int // persentil 10: sinyal klien yang lemah
	Median  int
}

// SummarizeSignals mengelompokkan klien nirkabel per AP. Nilai sinyal di luar -100..-10 dBm diabaikan
// (beberapa versi controller mengisi 0 atau angka positif bila belum ada data).
func SummarizeSignals(sta []Station) []APSignal {
	by := map[string][]int{}
	for _, s := range sta {
		if s.IsWired || s.Signal == nil || *s.Signal < -100 || *s.Signal > -10 {
			continue
		}
		ap := strings.ToLower(strings.TrimSpace(s.APMAC))
		if ap == "" {
			continue
		}
		by[ap] = append(by[ap], *s.Signal)
	}
	out := make([]APSignal, 0, len(by))
	for ap, v := range by {
		sort.Ints(v)
		out = append(out, APSignal{APMAC: ap, Clients: len(v), Weak: v[len(v)/10], Median: v[len(v)/2]})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].APMAC < out[j].APMAC })
	return out
}

// saveSignals menyimpan ringkasan sinyal dan membuang data lebih dari 7 hari.
func (r *Runner) saveSignals(ctx context.Context, ctl int64, sig []APSignal, now time.Time) error {
	for _, s := range sig {
		if _, err := r.DB.Exec(ctx, `INSERT INTO unifi_ap_signal (controller_id, ap_mac, at, clients, weak_dbm, median_dbm) VALUES ($1, $2, $3, $4, $5, $6)
			ON CONFLICT DO NOTHING`, ctl, s.APMAC, now, s.Clients, s.Weak, s.Median); err != nil {
			return err
		}
	}
	_, err := r.DB.Exec(ctx, `DELETE FROM unifi_ap_signal WHERE controller_id = $1 AND at < $2`, ctl, now.Add(-7*24*time.Hour))
	return err
}
