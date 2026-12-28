// Package ipmap membaca lease DHCP dan tabel ARP (beserta nama host dan komentar) langsung dari router, lalu
// mengisi catatan IP di IPAM secara otomatis. HANYA BACA: MikroTik lewat SSH dengan perintah print yang ditentukan
// kode ini, FortiGate lewat REST API dengan token yang sebaiknya berprofil admin baca saja.
package ipmap

import (
	"encoding/json"
	"net"
	"regexp"
	"strings"
)

// Entry satu alamat yang terlihat di router.
type Entry struct {
	IP, Kind, MAC, Hostname, Comment, Iface, Status string
	Static                                          bool
}

// Name nama terbaik untuk catatan IP: komentar (diisi engineer di router) lalu nama host dari klien DHCP.
func (e Entry) Name() string {
	if c := strings.TrimSpace(e.Comment); c != "" {
		return c
	}
	return strings.TrimSpace(e.Hostname)
}

// MikroTikCommands perintah baca RouterOS (print saja, tanpa halaman). Urutan: lease DHCP lalu ARP.
var MikroTikCommands = []string{
	"/ip dhcp-server lease print terse without-paging",
	"/ip arp print terse without-paging",
}

var (
	reKey    = regexp.MustCompile(`(?:^|\s)([a-z][a-z0-9-]*)=`)
	reIndex  = regexp.MustCompile(`^\s*(\d+)\s+([A-Za-z]*)\s`)
	reInline = regexp.MustCompile(`;;;\s*(.*?)\s*(?:\s[a-z][a-z0-9-]*=|$)`)
)

// parseKV membaca pasangan key=value dari satu baris "print terse". RouterOS tidak selalu memberi tanda kutip pada
// nilai yang berisi spasi (mis. comment=HP - HCGA), jadi nilai tanpa kutip berlanjut sampai key berikutnya.
func parseKV(line string) map[string]string {
	kv := map[string]string{}
	pos := 0
	for pos < len(line) {
		m := reKey.FindStringSubmatchIndex(line[pos:])
		if m == nil {
			break
		}
		key := line[pos+m[2] : pos+m[3]]
		start := pos + m[1]
		if start < len(line) && line[start] == '"' {
			end := start + 1
			for end < len(line) && line[end] != '"' {
				if line[end] == '\\' {
					end++
				}
				end++
			}
			if end >= len(line) {
				end = len(line) - 1
			}
			if _, dup := kv[key]; !dup {
				kv[key] = unquote(line[start : end+1])
			}
			pos = end + 1
			continue
		}
		next := reKey.FindStringIndex(line[start:])
		end := len(line)
		if next != nil {
			end = start + next[0]
		}
		if _, dup := kv[key]; !dup {
			kv[key] = strings.TrimSpace(line[start:end])
		}
		pos = end
	}
	return kv
}

func unquote(v string) string {
	if len(v) >= 2 && v[0] == '"' && v[len(v)-1] == '"' {
		v = strings.ReplaceAll(v[1:len(v)-1], `\"`, `"`)
	}
	return v
}

func normMAC(m string) string {
	hw, err := net.ParseMAC(strings.TrimSpace(m))
	if err != nil || len(hw) != 6 {
		return ""
	}
	return strings.ToUpper(hw.String())
}

func validIP(s string) string {
	ip := net.ParseIP(strings.TrimSpace(s))
	if ip == nil || ip.To4() == nil {
		return ""
	}
	return ip.To4().String()
}

// ParseMikroTik mengurai keluaran "print terse" RouterOS. Setiap entri satu baris: nomor, bendera (D dinamis,
// X nonaktif, I tidak sah), lalu pasangan kunci=nilai. Komentar bisa berupa comment=... atau ";;; teks".
func ParseMikroTik(kind, out string) []Entry {
	var res []Entry
	pending := "" // komentar ";;;" yang tertulis di baris sendiri sebelum entrinya
	for _, line := range strings.Split(strings.ReplaceAll(out, "\r\n", "\n"), "\n") {
		t := strings.TrimSpace(line)
		if t == "" || strings.HasPrefix(t, "Flags:") || strings.HasPrefix(t, "Columns:") {
			continue
		}
		kv := parseKV(t)
		if _, ok := kv["address"]; !ok {
			if i := strings.Index(t, ";;;"); i >= 0 {
				pending = strings.TrimSpace(t[i+3:])
			}
			continue
		}
		flags := ""
		if m := reIndex.FindStringSubmatch(line); m != nil {
			flags = strings.ToUpper(m[2])
		}
		if strings.ContainsAny(flags, "XI") || strings.EqualFold(kv["disabled"], "yes") || strings.EqualFold(kv["invalid"], "yes") {
			pending = ""
			continue
		}
		ip := validIP(kv["address"])
		if ip == "" {
			pending = ""
			continue
		}
		e := Entry{IP: ip, Kind: kind, MAC: normMAC(kv["mac-address"]), Hostname: kv["host-name"], Comment: kv["comment"],
			Status: kv["status"], Static: !strings.Contains(flags, "D") && !strings.EqualFold(kv["dynamic"], "true")}
		if kind == "arp" {
			e.Iface = kv["interface"]
			if e.MAC == "" { // ARP belum lengkap
				pending = ""
				continue
			}
		} else {
			e.Iface = kv["server"]
		}
		if e.Comment == "" {
			if m := reInline.FindStringSubmatch(t); m != nil {
				e.Comment = m[1]
			} else {
				e.Comment = pending
			}
		}
		pending = ""
		res = append(res, e)
	}
	return res
}

// ParseFortiDHCP mengurai GET /api/v2/monitor/system/dhcp.
func ParseFortiDHCP(body []byte) ([]Entry, error) {
	var r struct {
		Results []struct {
			IP        string `json:"ip"`
			MAC       string `json:"mac"`
			Hostname  string `json:"hostname"`
			Interface string `json:"interface"`
			Status    string `json:"status"`
			Reserved  bool   `json:"reserved"`
			Type      string `json:"type"`
		} `json:"results"`
	}
	if err := json.Unmarshal(body, &r); err != nil {
		return nil, err
	}
	var res []Entry
	for _, x := range r.Results {
		if x.Type != "" && x.Type != "ipv4" {
			continue
		}
		if ip := validIP(x.IP); ip != "" {
			res = append(res, Entry{IP: ip, Kind: "dhcp", MAC: normMAC(x.MAC), Hostname: x.Hostname, Iface: x.Interface, Status: x.Status, Static: x.Reserved})
		}
	}
	return res, nil
}

// ParseFortiARP mengurai GET /api/v2/monitor/network/arp.
func ParseFortiARP(body []byte) ([]Entry, error) {
	var r struct {
		Results []struct {
			IP        string `json:"ip"`
			MAC       string `json:"mac"`
			Interface string `json:"interface"`
		} `json:"results"`
	}
	if err := json.Unmarshal(body, &r); err != nil {
		return nil, err
	}
	var res []Entry
	for _, x := range r.Results {
		ip, mac := validIP(x.IP), normMAC(x.MAC)
		if ip != "" && mac != "" && mac != "00:00:00:00:00:00" {
			res = append(res, Entry{IP: ip, Kind: "arp", MAC: mac, Iface: x.Interface})
		}
	}
	return res, nil
}
