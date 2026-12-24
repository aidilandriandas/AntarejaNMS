package profiles

import (
	"fmt"
	"math"
	"strings"
)

// Sumber: FORTINET-FORTIGATE-MIB (enterprises 12356, fnFortiGateMib .101), dokumen MIB publik Fortinet:
//   fgSystemInfo .4.1: fgSysVersion (1), fgSysCpuUsage (3, persen), fgSysMemUsage (4, persen),
//                      fgSysDiskUsage (6, MB), fgSysDiskCapacity (7, MB), fgSysSesCount (8)
//   fgHwSensorTable .4.3.2.1: fgHwSensorEntName (2), fgHwSensorEntValue (3, teks), fgHwSensorEntAlarmStatus (4, 0/1)
//   fgVpnTunTable .12.2.2.1: fgVpnTunEntPhase1Name (2), fgVpnTunEntPhase2Name (3), fgVpnTunEntRemGwyIp (4),
//                            fgVpnTunEntStatus (20: down 1, up 2)
//   fgHaInfo .13.1: fgHaSystemMode (1: standalone 1, activeActive 2, activePassive 3)
//   fgHaStatsTable .13.2.1.1: fgHaStatsSerial (2), fgHaStatsHostname (11), satu baris per anggota cluster
// Belum diverifikasi dengan snmpwalk FortiGate asli di lapangan; cocokkan sebelum dianggap final.

const (
	fgBase        = ".1.3.6.1.4.1.12356.101"
	fgSysVersion  = fgBase + ".4.1.1.0"
	fgSysCPU      = fgBase + ".4.1.3.0"
	fgSysMem      = fgBase + ".4.1.4.0"
	fgSysDiskUsed = fgBase + ".4.1.6.0"
	fgSysDiskCap  = fgBase + ".4.1.7.0"
	fgSysSessions = fgBase + ".4.1.8.0"
	fgHwName      = fgBase + ".4.3.2.1.2"
	fgHwValue     = fgBase + ".4.3.2.1.3"
	fgHwAlarm     = fgBase + ".4.3.2.1.4"
	fgVpnP1       = fgBase + ".12.2.2.1.2"
	fgVpnP2       = fgBase + ".12.2.2.1.3"
	fgVpnGw       = fgBase + ".12.2.2.1.4"
	fgVpnStatus   = fgBase + ".12.2.2.1.20"
	fgHaMode      = fgBase + ".13.1.1.0"
	fgHaSerial    = fgBase + ".13.2.1.1.2"
	fgHaHostname  = fgBase + ".13.2.1.1.11"
)

func init() {
	register(Profile{ID: "fortigate", Name: "Fortinet FortiGate", OIDPrefix: []string{fgBase + ".1"}, Probe: fgSysVersion, Collect: fortigate})
}

var fgHaModes = map[int]string{1: "standalone", 2: "active-active", 3: "active-passive"}

func fortigate(q Q) []Reading {
	s := scalars(q, map[string]string{"cpu": fgSysCPU, "mem": fgSysMem, "du": fgSysDiskUsed, "dc": fgSysDiskCap, "ses": fgSysSessions, "ha": fgHaMode})
	var out []Reading
	if v, ok := num(s["cpu"]); ok && v >= 0 && v <= 100 {
		out = append(out, Reading{Key: "cpu", Class: "cpu", Label: "CPU", Unit: "%", Value: v, Group: "sistem"})
	}
	if v, ok := num(s["mem"]); ok && v >= 0 && v <= 100 {
		out = append(out, Reading{Key: "memory", Class: "memory", Label: "Memori", Unit: "%", Value: v, Group: "sistem"})
	}
	if u, ok := num(s["du"]); ok {
		if c, ok := num(s["dc"]); ok && c > 0 {
			out = append(out, Reading{Key: "disk:fg", Class: "disk", Label: "Disk log", Unit: "%", Value: math.Round(u/c*1000) / 10, Group: "sistem"})
		}
	}
	if v, ok := num(s["ses"]); ok {
		out = append(out, Reading{Key: "fg:sessions", Class: "sessions", Label: "Session aktif", Value: v, Group: "sistem", Status: "ok"})
	}

	// Sensor hardware: nilai berupa teks yang satuannya tergantung sensor; status diambil dari alarm perangkat sendiri,
	// bukan dari ambang ANTAREJA, karena batas aman tiap model berbeda.
	hw := walks(q, map[string]string{"name": fgHwName, "val": fgHwValue, "alarm": fgHwAlarm})
	for _, idx := range sortedIdx(hw["name"]) {
		name := strings.TrimSpace(str(hw["name"][idx]))
		if name == "" {
			continue
		}
		r := Reading{Key: "fg:hw:" + slug(name), Class: fgHwClass(name), Label: name, Group: "lingkungan", Status: "ok"}
		text := strings.TrimSpace(str(hw["val"][idx]))
		if f, ok := num(firstField(text)); ok {
			r.Value = f
			r.Unit = fgHwUnit(r.Class)
		} else {
			r.Value = math.NaN()
			r.Text = text
		}
		if a, ok := num(hw["alarm"][idx]); ok && a == 1 {
			r.Status = "crit"
			if r.Text == "" {
				r.Text = strings.TrimSpace(fmt.Sprintf("%g %s, alarm", r.Value, r.Unit))
			} else {
				r.Text += ", alarm"
			}
		}
		out = append(out, r)
	}

	// Tunnel VPN IPsec: satu bacaan per phase 2. Tunnel dial-up yang tidak dipakai biasanya tidak muncul di tabel.
	vpn := walks(q, map[string]string{"p1": fgVpnP1, "p2": fgVpnP2, "gw": fgVpnGw, "st": fgVpnStatus})
	for _, idx := range sortedIdx(vpn["st"]) {
		st, ok := num(vpn["st"][idx])
		if !ok {
			continue
		}
		p1, p2 := strings.TrimSpace(str(vpn["p1"][idx])), strings.TrimSpace(str(vpn["p2"][idx]))
		name := p1
		if p2 != "" && p2 != p1 {
			name = p1 + " / " + p2
		}
		if name == "" {
			name = "tunnel " + idx
		}
		r := Reading{Key: "fg:vpn:" + slug(name), Class: "vpn", Label: "VPN " + name, Value: st, Text: "up", Status: "ok", Group: "jaringan"}
		if int(st) == 1 {
			r.Text, r.Status = "DOWN", "crit"
			if gw := str(vpn["gw"][idx]); gw != "" && gw != "0.0.0.0" {
				r.Text += " (gateway " + gw + ")"
			}
		}
		out = append(out, r)
	}

	// HA: bila mode cluster tetapi anggota yang terlihat kurang dari dua, satu unit hilang dari cluster.
	if v, ok := num(s["ha"]); ok {
		mode := fgHaModes[int(v)]
		if mode == "" {
			mode = fmt.Sprintf("mode %d", int(v))
		}
		r := Reading{Key: "fg:ha", Class: "ha", Label: "Cluster HA", Value: v, Text: mode, Status: "ok", Group: "sistem"}
		if int(v) != 1 {
			members, _ := q.Walk(fgHaSerial)
			if len(members) == 0 {
				members, _ = q.Walk(fgHaHostname)
			}
			r.Text = fmt.Sprintf("%s, %d anggota", mode, len(members))
			if len(members) < 2 {
				r.Status = "crit"
				r.Text = fmt.Sprintf("%s, hanya %d anggota terlihat", mode, len(members))
			}
		}
		out = append(out, r)
	}
	return out
}

func fgHwClass(name string) string {
	n := strings.ToLower(name)
	switch {
	case strings.Contains(n, "fan"):
		return "fan"
	case strings.Contains(n, "temp") || strings.Contains(n, "dts") || strings.Contains(n, "cpu core"):
		return "temperature"
	case strings.Contains(n, "psu") || strings.Contains(n, "power") || strings.Contains(n, "ps "):
		return "power_supply"
	case strings.Contains(n, "vin") || strings.Contains(n, "volt") || strings.HasPrefix(n, "+") || strings.HasSuffix(n, "v"):
		return "voltage"
	}
	return "hw"
}

func fgHwUnit(class string) string {
	switch class {
	case "fan":
		return "RPM"
	case "temperature":
		return "°C"
	case "voltage":
		return "V"
	}
	return ""
}
