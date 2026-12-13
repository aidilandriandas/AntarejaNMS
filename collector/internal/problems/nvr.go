package problems

import (
	"context"
	"fmt"
	"time"
)

// NvrChannel kamera yang menurut NVR terputus.
type NvrChannel struct {
	NvrID    int64
	NvrName  string
	Channel  int
	Name     string
	DeviceID *int64 // perangkat kamera di ANTAREJA (bila ada)
	Since    time.Time
}

// NvrConds: problem "nvr" per channel, kunci "nvr:<nvr>:<channel>". Dicatat di perangkat kamera bila terdaftar,
// kalau tidak di NVR-nya. Diredam bila perangkatnya down (ping sudah jadi problem), induknya down, atau maintenance.
func NvrConds(list []NvrChannel, devs []Device) []Cond {
	byID := make(map[int64]*Device, len(devs))
	for i := range devs {
		byID[devs[i].ID] = &devs[i]
	}
	var out []Cond
	for _, n := range list {
		target := n.NvrID
		if n.DeviceID != nil {
			target = *n.DeviceID
		}
		d, ok := byID[target]
		if !ok {
			continue
		}
		c := Cond{DeviceID: d.ID, Kind: "nvr", Sensor: fmt.Sprintf("nvr:%d:%d", n.NvrID, n.Channel), Severity: "average",
			Title:  trimKey2(fmt.Sprintf("%s: terputus dari NVR %s", n.Name, n.NvrName), 250),
			Detail: trimKey2(fmt.Sprintf("NVR %s channel %d melaporkan kamera terputus sejak %s", n.NvrName, n.Channel, n.Since.Local().Format("02/01 15:04")), 500)}
		if d.InMaintenance != "" {
			c.Suppressed, c.SupNote = "maintenance", "maintenance: "+d.InMaintenance
		} else if anc := downAncestor(*d, byID); anc != nil {
			c.Suppressed, c.SupNote = "parent", "terdampak: induk "+anc.Name+" down"
		} else if d.Status == "down" {
			c.Suppressed, c.SupNote = "parent", "terdampak: perangkatnya sendiri down"
		} else if nv, ok := byID[n.NvrID]; ok && nv.Status == "down" && d.ID != nv.ID {
			c.Suppressed, c.SupNote = "parent", "terdampak: NVR "+nv.Name+" down"
		}
		out = append(out, c)
	}
	return out
}

// Hanya NVR yang terakhir terbaca baik: status dari NVR yang gagal dibaca sudah basi.
func (e *Engine) loadNvr(ctx context.Context) ([]NvrChannel, error) {
	rows, err := e.DB.Query(ctx, `SELECT c.nvr_device_id, d.name, c.channel, COALESCE(c.name, ''), c.device_id, c.state_since
		FROM nvr_channels c JOIN nvr_sources s ON s.device_id = c.nvr_device_id JOIN devices d ON d.id = c.nvr_device_id
		WHERE s.enabled AND s.status = 'ok' AND c.online = false`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []NvrChannel
	for rows.Next() {
		var n NvrChannel
		if err := rows.Scan(&n.NvrID, &n.NvrName, &n.Channel, &n.Name, &n.DeviceID, &n.Since); err != nil {
			return nil, err
		}
		out = append(out, n)
	}
	return out, rows.Err()
}
