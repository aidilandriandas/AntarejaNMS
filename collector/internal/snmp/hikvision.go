package snmp

import (
	"strings"
	"time"

	"github.com/gosnmp/gosnmp"
)

// HIK-DEVICE-MIB (enterprises 39165, cabang devicemib .1). Kamera Hikvision dengan firmware tertentu hanya
// membuka cabang ini lewat SNMP, tanpa grup system SNMPv2-MIB. Diverifikasi dengan snmpwalk kamera
// DS-2CD1143G2-LIU firmware V5.8.41: deviceType, softwVersion, manufacturer, sysTime ("YYYY-MM-DD HH:MM:SS").
const (
	HikvisionPrefix   = ".1.3.6.1.4.1.39165"
	oidHikDeviceType  = HikvisionPrefix + ".1.1.0"
	oidHikSoftwVer    = HikvisionPrefix + ".1.3.0"
	oidHikManufacture = HikvisionPrefix + ".1.6.0"
	oidHikSysTime     = HikvisionPrefix + ".1.19.0"
)

// hikvisionSystem mengisi identitas dari HIK-DEVICE-MIB bila grup system kosong. ObjectID diisi awalan
// enterprise Hikvision supaya profil sensor dan inventaris mengenali perangkat. Uptime tidak tersedia.
func hikvisionSystem(g *gosnmp.GoSNMP) (System, bool) {
	var s System
	pkt, err := getAll(g, []string{oidHikDeviceType, oidHikSoftwVer, oidHikManufacture})
	if err != nil || pkt == nil {
		return s, false
	}
	var model, ver, vendor string
	for _, v := range pkt.Variables {
		if missing(v) {
			continue
		}
		switch v.Name {
		case oidHikDeviceType:
			model = text(v.Value)
		case oidHikSoftwVer:
			ver = text(v.Value)
		case oidHikManufacture:
			vendor = text(v.Value)
		}
	}
	if model == "" && ver == "" {
		return s, false
	}
	if vendor == "" {
		vendor = "Hikvision"
	}
	s.Descr = strings.TrimSpace(vendor + " " + model)
	if ver != "" {
		s.Descr += " firmware " + ver
	}
	s.ObjectID = HikvisionPrefix
	s.NoUptime = true
	return s, true
}

// parseHikTime membaca sysTime Hikvision. Tidak ada zona waktu: jam lokal kamera.
func parseHikTime(s string) (time.Time, bool) {
	t, err := time.ParseInLocation("2006-01-02 15:04:05", strings.TrimSpace(s), time.UTC)
	return t, err == nil
}
