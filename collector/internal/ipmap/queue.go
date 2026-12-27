package ipmap

import (
	"context"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

// QueueCommand membaca simple queue MikroTik (hanya tampil). Dijalankan sebelum perintah DHCP dan ARP,
// jadi bila user tidak punya izin melihat queue, pembacaan DHCP dan ARP tetap jalan.
const QueueCommand = "/queue simple print terse without-paging"

// Queue adalah satu simple queue di router.
type Queue struct {
	Name, Target, Parent, Kind, Comment string
	MaxUp, MaxDown, LimitUp, LimitDown  int64 // bit per detik; 0 = tanpa batas
	Disabled, Dynamic                   bool
}

// ParseRate mengubah "10M", "512k", "1.5M", "1G", "0" menjadi bit per detik (k = 1000, seperti RouterOS).
func ParseRate(s string) int64 {
	s = strings.TrimSpace(s)
	if s == "" {
		return 0
	}
	mul := 1.0
	switch s[len(s)-1] {
	case 'k', 'K':
		mul, s = 1e3, s[:len(s)-1]
	case 'M':
		mul, s = 1e6, s[:len(s)-1]
	case 'G':
		mul, s = 1e9, s[:len(s)-1]
	}
	v, err := strconv.ParseFloat(s, 64)
	if err != nil || v < 0 {
		return 0
	}
	return int64(v * mul)
}

// pair memecah "upload/download" (urutan RouterOS: target upload dulu, lalu download).
func pair(s string) (int64, int64) {
	up, down, ok := strings.Cut(s, "/")
	if !ok {
		r := ParseRate(s)
		return r, r
	}
	return ParseRate(up), ParseRate(down)
}

// ParseQueues membaca keluaran "/queue simple print terse".
func ParseQueues(out string) []Queue {
	var res []Queue
	pending := ""
	for _, line := range strings.Split(strings.ReplaceAll(out, "\r\n", "\n"), "\n") {
		t := strings.TrimSpace(line)
		if t == "" || strings.HasPrefix(t, "Flags:") || strings.HasPrefix(t, "Columns:") {
			continue
		}
		kv := map[string]string{}
		for _, m := range reKV.FindAllStringSubmatch(t, -1) {
			kv[m[1]] = unquote(m[2])
		}
		if _, ok := kv["name"]; !ok {
			if i := strings.Index(t, ";;;"); i >= 0 {
				pending = strings.TrimSpace(t[i+3:])
			}
			continue
		}
		if _, ok := kv["target"]; !ok {
			pending = ""
			continue
		}
		flags := ""
		if m := reIndex.FindStringSubmatch(line); m != nil {
			flags = strings.ToUpper(m[2])
		}
		q := Queue{Name: kv["name"], Target: kv["target"], Parent: kv["parent"], Kind: kv["queue"], Comment: kv["comment"],
			Disabled: strings.Contains(flags, "X") || strings.EqualFold(kv["disabled"], "yes"), Dynamic: strings.Contains(flags, "D")}
		if q.Parent == "none" {
			q.Parent = ""
		}
		q.MaxUp, q.MaxDown = pair(kv["max-limit"])
		q.LimitUp, q.LimitDown = pair(kv["limit-at"])
		if q.Comment == "" {
			if m := reInline.FindStringSubmatch(t); m != nil {
				q.Comment = m[1]
			} else {
				q.Comment = pending
			}
		}
		pending = ""
		if len(q.Name) > 128 {
			q.Name = q.Name[:128]
		}
		if len(q.Target) > 1000 {
			q.Target = q.Target[:1000]
		}
		if len(q.Comment) > 255 {
			q.Comment = q.Comment[:255]
		}
		res = append(res, q)
	}
	return res
}

// SaveQueues mengganti daftar queue milik router dengan hasil baca terbaru.
func SaveQueues(ctx context.Context, db *pgxpool.Pool, reporter int64, qs []Queue) error {
	return pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
		if _, err := tx.Exec(ctx, `DELETE FROM router_queues WHERE reporter_id = $1`, reporter); err != nil {
			return err
		}
		for i, q := range qs {
			if _, err := tx.Exec(ctx, `INSERT INTO router_queues (reporter_id, pos, name, target, parent, queue_kind, max_up, max_down, limit_up, limit_down, disabled, dynamic, comment)
				VALUES ($1, $2, $3, $4, NULLIF($5, ''), NULLIF($6, ''), $7, $8, $9, $10, $11, $12, NULLIF($13, ''))`,
				reporter, i, q.Name, q.Target, q.Parent, q.Kind, q.MaxUp, q.MaxDown, q.LimitUp, q.LimitDown, q.Disabled, q.Dynamic, q.Comment); err != nil {
				return err
			}
		}
		return nil
	})
}
