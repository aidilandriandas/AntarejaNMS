package profiles

import "strings"

// Sumber: HIK-DEVICE-MIB (enterprises 39165, devicemib .1): cpuPercent (7), diskSize (8), diskPercent (9),
// memUsed (11). Nilai berupa teks, mis. "35 PERCENT", "0.0 GB". Diverifikasi dengan snmpwalk kamera
// DS-2CD1143G2-LIU firmware V5.8.41.

const (
	hikDeviceType  = ".1.3.6.1.4.1.39165.1.1.0"
	hikCPUPercent  = ".1.3.6.1.4.1.39165.1.7.0"
	hikDiskSize    = ".1.3.6.1.4.1.39165.1.8.0"
	hikDiskPercent = ".1.3.6.1.4.1.39165.1.9.0"
	hikMemUsed     = ".1.3.6.1.4.1.39165.1.11.0"
)

func init() {
	register(Profile{ID: "hikvision", Name: "Hikvision (kamera/NVR)", OIDPrefix: []string{".1.3.6.1.4.1.39165"}, Probe: hikDeviceType, Collect: hikvision})
}

func hikvision(q Q) []Reading {
	v := scalars(q, map[string]string{"cpu": hikCPUPercent, "dsize": hikDiskSize, "disk": hikDiskPercent, "mem": hikMemUsed})
	var out []Reading
	if f, ok := hikPercent(v["cpu"]); ok {
		out = append(out, Reading{Key: "cpu", Class: "cpu", Label: "CPU", Unit: "%", Value: f, Group: "sistem"})
	}
	if f, ok := hikPercent(v["mem"]); ok {
		// Kamera sehat pun melaporkan memori terpakai sangat tinggi (96% pada kamera uji) karena buffer video
		// dipesan di depan, jadi nilainya ditampilkan tanpa ambang agar tidak memicu problem palsu.
		out = append(out, Reading{Key: "memory", Class: "memory", Label: "Memori terpakai", Unit: "%", Value: f, Group: "sistem", Status: "ok"})
	}
	// Persentase disk hanya berarti bila ada kartu memori / HDD (diskSize lebih dari nol)
	if size, ok := num(firstField(str(v["dsize"]))); ok && size > 0 {
		if f, ok := hikPercent(v["disk"]); ok {
			out = append(out, Reading{Key: "disk:hik", Class: "disk", Label: "Penyimpanan terpakai", Unit: "%", Value: f, Group: "sistem"})
		}
	}
	return out
}

// hikPercent membaca "35 PERCENT" atau "35".
func hikPercent(v any) (float64, bool) {
	if v == nil {
		return 0, false
	}
	f, ok := num(firstField(str(v)))
	if !ok || f < 0 || f > 100 {
		return 0, false
	}
	return f, true
}

func firstField(s string) string {
	if f := strings.Fields(s); len(f) > 0 {
		return f[0]
	}
	return ""
}
