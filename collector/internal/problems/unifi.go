package problems

import (
	"context"
	"encoding/json"
	"fmt"
	"strings"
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

// UnifiSite kesehatan satu site di controller, dicatat pada perangkat AnchorID (lihat loadUnifiSites).
type UnifiSite struct {
	ControllerID int64
	Controller   string
	Site         string
	AnchorID     int64
	Readable     bool              // controller terakhir terbaca baik dan stat/health ada
	Health       map[string]string // subsystem -> status
	Pending      []string          // nama perangkat yang bisa di-update firmware-nya
}

var unifiSubsystems = []string{"wan", "www", "lan", "wlan", "vpn"}

func unifiSubLabel(s string) string {
	switch s {
	case "www":
		return "internet (WWW)"
	case "wlan":
		return "WLAN"
	}
	return strings.ToUpper(s)
}

// UnifiSiteConds: problem "unifi_health" per subsystem yang tidak "ok" dan "unifi_update" bila ada firmware baru.
// Bila controller tidak terbaca, kondisi dibiarkan (unknown) supaya problem tidak tertutup palsu.
func UnifiSiteConds(list []UnifiSite, devs []Device) ([]Cond, []string) {
	byID := make(map[int64]*Device, len(devs))
	for i := range devs {
		byID[devs[i].ID] = &devs[i]
	}
	var out []Cond
	var unknown []string
	for _, u := range list {
		d, ok := byID[u.AnchorID]
		if !ok {
			continue
		}
		hKey := func(sub string) string { return fmt.Sprintf("unifih:%d:%s", u.ControllerID, sub) }
		upKey := fmt.Sprintf("unifiup:%d", u.ControllerID)
		if !u.Readable {
			for _, s := range unifiSubsystems {
				unknown = append(unknown, SensorKey(d.ID, hKey(s)))
			}
			unknown = append(unknown, SensorKey(d.ID, upKey))
			continue
		}
		site := u.Site
		if site == "" || site == "default" {
			site = "default"
		}
		suppress := func(c *Cond) {
			if d.InMaintenance != "" {
				c.Suppressed, c.SupNote = "maintenance", "maintenance: "+d.InMaintenance
			}
		}
		for _, s := range unifiSubsystems {
			st, ok := u.Health[s]
			if !ok || st == "ok" {
				continue
			}
			sev, label := "info", "tidak diketahui"
			switch st {
			case "error":
				sev, label = "average", "bermasalah"
			case "warning":
				sev, label = "warning", "ada peringatan"
			case "unknown", "":
			default:
				label = st
			}
			c := Cond{DeviceID: d.ID, Kind: "unifi_health", Sensor: hKey(s), Severity: sev,
				Title:  trimKey2(fmt.Sprintf("UniFi %s: subsystem %s %s di site %s", u.Controller, unifiSubLabel(s), label, site), 250),
				Detail: trimKey2(fmt.Sprintf("status %q dari stat/health controller %s", st, u.Controller), 500)}
			suppress(&c)
			out = append(out, c)
		}
		if n := len(u.Pending); n > 0 {
			names := strings.Join(u.Pending, ", ")
			c := Cond{DeviceID: d.ID, Kind: "unifi_update", Sensor: upKey, Severity: "info",
				Title:  trimKey2(fmt.Sprintf("UniFi %s: %d perangkat bisa di-update firmware di site %s", u.Controller, n, site), 250),
				Detail: trimKey2("Update dari UniFi Controller setelah dijadwalkan. Perangkat: "+names, 500)}
			suppress(&c)
			out = append(out, c)
		}
	}
	return out, unknown
}

// loadUnifiSites: perangkat tempat problem dicatat dipilih dari setelan controller, lalu perangkat yang host-nya
// sama dengan alamat controller, lalu gateway UniFi di controller itu. Tanpa perangkat, problem site tidak dibuat.
func (e *Engine) loadUnifiSites(ctx context.Context) ([]UnifiSite, error) {
	rows, err := e.DB.Query(ctx, `SELECT c.id, c.name, c.site, c.status = 'ok' AND c.health IS NOT NULL, COALESCE(c.health, '[]'::jsonb)::text,
		COALESCE(c.device_id,
			(SELECT d.id FROM devices d WHERE d.enabled AND lower(d.host) = lower(substring(c.url from '^[A-Za-z]+://\[?([^/:\]]+)')) ORDER BY d.id LIMIT 1),
			(SELECT u.device_id FROM unifi_devices u WHERE u.controller_id = c.id AND u.device_id IS NOT NULL AND u.type IN ('udm', 'ugw', 'uxg', 'ucg') ORDER BY u.id LIMIT 1)),
		COALESCE((SELECT array_agg(COALESCE(NULLIF(u.name, ''), u.mac) ORDER BY u.name) FROM unifi_devices u
			WHERE u.controller_id = c.id AND u.upgradable AND u.adopted AND NOT u.disabled), '{}')
		FROM unifi_controllers c WHERE c.enabled`)
	if err != nil {
		return nil, err
	}
	defer rows.Close()
	var out []UnifiSite
	for rows.Next() {
		var u UnifiSite
		var raw string
		var anchor *int64
		if err := rows.Scan(&u.ControllerID, &u.Controller, &u.Site, &u.Readable, &raw, &anchor, &u.Pending); err != nil {
			return nil, err
		}
		if anchor == nil {
			continue
		}
		u.AnchorID = *anchor
		var hs []struct{ Subsystem, Status string }
		_ = json.Unmarshal([]byte(raw), &hs)
		u.Health = make(map[string]string, len(hs))
		for _, h := range hs {
			u.Health[h.Subsystem] = h.Status
		}
		out = append(out, u)
	}
	return out, rows.Err()
}
