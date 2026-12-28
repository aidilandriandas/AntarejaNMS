package ipmap

import (
	"context"
	"encoding/json"
	"net"
	"strconv"
	"strings"

	"github.com/jackc/pgx/v5"
	"github.com/jackc/pgx/v5/pgxpool"
)

// Perintah baca alamat interface dan VLAN di RouterOS (hanya tampil). Bila user tidak berizin, pembacaan lain tetap jalan.
const (
	AddressCommand = "/ip address print terse without-paging"
	VlanCommand    = "/interface vlan print terse without-paging"
)

// Network adalah satu subnet yang terpasang di interface router.
type Network struct {
	CIDR, Gateway, Iface, Comment string
	VLAN                          int
	Dynamic, Disabled             bool
}

// netOf mengubah "10.24.5.1/24" menjadi ("10.24.5.0/24", "10.24.5.1"). Hanya IPv4 /8 sampai /30.
func netOf(addr string) (string, string, bool) {
	ip, n, err := net.ParseCIDR(strings.TrimSpace(addr))
	if err != nil || ip.To4() == nil {
		return "", "", false
	}
	ones, _ := n.Mask.Size()
	if ones < 8 || ones > 30 || ip.IsLoopback() || ip.IsLinkLocalUnicast() {
		return "", "", false
	}
	return n.String(), ip.String(), true
}

// ParseVlans membaca "/interface vlan print terse" menjadi nama interface ke nomor VLAN.
func ParseVlans(out string) map[string]int {
	res := map[string]int{}
	for _, line := range strings.Split(strings.ReplaceAll(out, "\r\n", "\n"), "\n") {
		kv := map[string]string{}
		for _, m := range reKV.FindAllStringSubmatch(line, -1) {
			kv[m[1]] = unquote(m[2])
		}
		if v, err := strconv.Atoi(kv["vlan-id"]); err == nil && v >= 1 && v <= 4094 && kv["name"] != "" {
			res[kv["name"]] = v
		}
	}
	return res
}

// ParseAddresses membaca "/ip address print terse". vlans boleh nil.
func ParseAddresses(out string, vlans map[string]int) []Network {
	var res []Network
	seen := map[string]bool{}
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
		cidr, gw, ok := netOf(kv["address"])
		if !ok || strings.Contains(flags, "I") || seen[cidr] {
			pending = ""
			continue
		}
		seen[cidr] = true
		n := Network{CIDR: cidr, Gateway: gw, Iface: kv["interface"], Comment: kv["comment"],
			Dynamic: strings.Contains(flags, "D"), Disabled: strings.Contains(flags, "X") || strings.EqualFold(kv["disabled"], "yes")}
		if n.Comment == "" {
			if m := reInline.FindStringSubmatch(t); m != nil {
				n.Comment = m[1]
			} else {
				n.Comment = pending
			}
		}
		pending = ""
		n.VLAN = vlans[n.Iface]
		if n.VLAN == 0 {
			n.VLAN = vlans[kv["actual-interface"]]
		}
		res = append(res, n.trim())
	}
	return res
}

func (n Network) trim() Network {
	if len(n.Iface) > 64 {
		n.Iface = n.Iface[:64]
	}
	if len(n.Comment) > 255 {
		n.Comment = n.Comment[:255]
	}
	return n
}

// ParseFortiInterfaces mengurai GET /api/v2/cmdb/system/interface (field ip berbentuk "alamat netmask").
func ParseFortiInterfaces(body []byte) ([]Network, error) {
	var doc struct {
		Results []struct {
			Name        string `json:"name"`
			IP          string `json:"ip"`
			Mode        string `json:"mode"`
			Status      string `json:"status"`
			Alias       string `json:"alias"`
			Description string `json:"description"`
			VlanID      int    `json:"vlanid"`
		} `json:"results"`
	}
	if err := json.Unmarshal(body, &doc); err != nil {
		return nil, err
	}
	var res []Network
	seen := map[string]bool{}
	for _, r := range doc.Results {
		f := strings.Fields(r.IP)
		if len(f) != 2 || f[0] == "0.0.0.0" {
			continue
		}
		m := net.ParseIP(f[1]).To4()
		if m == nil {
			continue
		}
		ones, _ := net.IPMask(m).Size()
		cidr, gw, ok := netOf(f[0] + "/" + strconv.Itoa(ones))
		if !ok || seen[cidr] {
			continue
		}
		seen[cidr] = true
		c := r.Alias
		if c == "" {
			c = r.Description
		}
		n := Network{CIDR: cidr, Gateway: gw, Iface: r.Name, Comment: c, Dynamic: r.Mode == "dhcp" || r.Mode == "pppoe", Disabled: r.Status == "down"}
		if r.VlanID >= 1 && r.VlanID <= 4094 {
			n.VLAN = r.VlanID
		}
		res = append(res, n.trim())
	}
	return res, nil
}

// SaveNetworks mengganti daftar subnet interface milik router dengan hasil baca terbaru.
func SaveNetworks(ctx context.Context, db *pgxpool.Pool, reporter int64, ns []Network) error {
	return pgx.BeginFunc(ctx, db, func(tx pgx.Tx) error {
		if _, err := tx.Exec(ctx, `DELETE FROM router_networks WHERE reporter_id = $1`, reporter); err != nil {
			return err
		}
		for _, n := range ns {
			var vlan any
			if n.VLAN > 0 {
				vlan = n.VLAN
			}
			if _, err := tx.Exec(ctx, `INSERT INTO router_networks (reporter_id, cidr, gateway, iface, vlan, comment, dynamic, disabled)
				VALUES ($1, $2::cidr, NULLIF($3, '')::inet, NULLIF($4, ''), $5, NULLIF($6, ''), $7, $8) ON CONFLICT DO NOTHING`,
				reporter, n.CIDR, n.Gateway, n.Iface, vlan, n.Comment, n.Dynamic, n.Disabled); err != nil {
				return err
			}
		}
		return nil
	})
}
