package problems

import (
	"context"
	"fmt"
	"time"
)

// Unifi perangkat UniFi yang menurut controller tidak tersambung (terputus, heartbeat terlewat, galat inform, terisolasi).
type Unifi struct {
	DeviceID   int64
	MAC, Name  string
	Controller string
	StateLabel string
	Since      time.Time
}

// UnifiConds: problem "unifi" per perangkat, kunci "unifi:<mac>". Ikut maintenance dan korelasi induk.
// Bila perangkatnya sendiri sudah down (ping), problem ini diredam supaya tidak dobel.
func UnifiConds(list []Unifi, devs []Device) []Cond {
	byID := make(map[int64]*Device, len(devs))
	for i := range devs {
		byID[devs[i].ID] = &devs[i]
	}
	var out []Cond
	for _, u := range list {
		d, ok := byID[u.DeviceID]
		if !ok {
			continue
		}
		c := Cond{DeviceID: d.ID, Kind: "unifi", Sensor: "unifi:" + u.MAC, Severity: "average",
			Title:  trimKey2(fmt.Sprintf("%s: %s di UniFi Controller", d.Name, u.StateLabel), 250),
			Detail: trimKey2(fmt.Sprintf("Controller %s, perangkat UniFi %s (%s) sejak %s", u.Controller, u.Name, u.MAC, u.Since.Local().Format("02/01 15:04")), 500)}
		if d.InMaintenance != "" {
			c.Suppressed, c.SupNote = "maintenance", "maintenance: "+d.InMaintenance
		} else if anc := downAncestor(*d, byID); anc != nil {
			c.Suppressed, c.SupNote = "parent", "terdampak: induk "+anc.Name+" down"
		} else if d.Status == "down" {
			c.Suppressed, c.SupNote = "parent", "terdampak: perangkatnya sendiri down"
		}
		out = append(out, c)
	}
	return out
}

// Hanya controller yang terakhir terbaca baik: data perangkat dari controller yang gagal dibaca sudah basi.
func (e *Engine) loadUnifi(ctx context.Context) ([]Unifi, error) {
	rows, err := e.DB.Query(ctx, `SELECT u.device_id, u.mac, COALESCE(u.name, ''), c.name, u.state, u.state_since
		FROM unifi_devices u JOIN unifi_controllers c ON c.id = u.controller_id
		WHERE c.enabled AND c.status = 'ok' AND u.device_id IS NOT NULL AND u.adopted AND NOT u.disabled AND u.state IN (0, 6, 9, 11)`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []Unifi
	for rows.Next() {
		var u Unifi
		var st int16
		if err := rows.Scan(&u.DeviceID, &u.MAC, &u.Name, &u.Controller, &st, &u.Since); err != nil {
			return nil, err
		}
		u.StateLabel = unifiState(int(st))
		out = append(out, u)
	}
	return out, rows.Err()
}

func unifiState(s int) string {
	switch s {
	case 0:
		return "terputus"
	case 6:
		return "heartbeat terlewat"
	case 9:
		return "galat inform"
	case 11:
		return "terisolasi"
	}
	return fmt.Sprintf("status %d", s)
}
