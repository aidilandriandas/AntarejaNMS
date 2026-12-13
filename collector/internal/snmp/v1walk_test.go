package snmp

import (
	"fmt"
	"net"
	"sort"
	"strconv"
	"strings"
	"sync/atomic"
	"testing"
	"time"

	"github.com/gosnmp/gosnmp"
)

func oidLess(a, b string) bool {
	pa, pb := strings.Split(strings.TrimPrefix(a, "."), "."), strings.Split(strings.TrimPrefix(b, "."), ".")
	for i := 0; i < len(pa) && i < len(pb); i++ {
		x, _ := strconv.Atoi(pa[i])
		y, _ := strconv.Atoi(pb[i])
		if x != y {
			return x < y
		}
	}
	return len(pa) < len(pb)
}

// fakeAgentV1 meniru agen SNMPv1 yang lambat (mis. radio airMAX): GET dan GETNEXT, noSuchName di ujung MIB,
// tiap jawaban ditunda `delay`, dan jumlah permintaan dihitung.
func fakeAgentV1(t *testing.T, vals map[string]gosnmp.SnmpPDU, delay time.Duration, reqs *atomic.Int64) int {
	t.Helper()
	keys := make([]string, 0, len(vals))
	for k := range vals {
		keys = append(keys, k)
	}
	sort.Slice(keys, func(i, j int) bool { return oidLess(keys[i], keys[j]) })
	conn, err := net.ListenPacket("udp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { conn.Close() })
	dec := &gosnmp.GoSNMP{Version: gosnmp.Version1, Community: "public"}
	go func() {
		buf := make([]byte, 65535)
		for {
			n, addr, err := conn.ReadFrom(buf)
			if err != nil {
				return
			}
			req, err := dec.SnmpDecodePacket(buf[:n])
			if err != nil {
				continue
			}
			reqs.Add(1)
			time.Sleep(delay)
			resp := &gosnmp.SnmpPacket{Version: gosnmp.Version1, Community: req.Community, PDUType: gosnmp.GetResponse, RequestID: req.RequestID}
			for i, v := range req.Variables {
				var r gosnmp.SnmpPDU
				var ok bool
				if req.PDUType == gosnmp.GetNextRequest {
					j := sort.Search(len(keys), func(k int) bool { return oidLess(v.Name, keys[k]) })
					if j < len(keys) {
						r, ok = vals[keys[j]], true
						r.Name = keys[j]
					}
				} else if r, ok = vals[v.Name]; ok {
					r.Name = v.Name
				}
				if !ok { // SNMPv1: satu OID gagal, seluruh PDU ditolak
					resp.Error, resp.ErrorIndex = gosnmp.NoSuchName, uint8(i+1)
					resp.Variables = req.Variables
					break
				}
				resp.Variables = append(resp.Variables, r)
			}
			if out, err := resp.MarshalMsg(); err == nil {
				_, _ = conn.WriteTo(out, addr)
			}
		}
	}()
	return conn.LocalAddr().(*net.UDPAddr).Port
}

func TestInterfacesV1ReadsColumnsTogether(t *testing.T) {
	vals := map[string]gosnmp.SnmpPDU{oidSysDescr: {Type: gosnmp.OctetString, Value: []byte("Linux 2.6.32 airOS")}}
	names := []string{"lo", "eth0", "eth1", "wifi0", "ath0", "br0", "br1", "eth0.20", "ath0.20", "br20", "gre0", "teql0"}
	for i, nm := range names {
		idx := i + 1
		col := func(c string) string { return fmt.Sprintf("%s.%d", ifColumns[c], idx) }
		vals[col("descr")] = gosnmp.SnmpPDU{Type: gosnmp.OctetString, Value: []byte(nm)}
		vals[col("type")] = gosnmp.SnmpPDU{Type: gosnmp.Integer, Value: 6}
		vals[col("speed")] = gosnmp.SnmpPDU{Type: gosnmp.Gauge32, Value: uint(100_000_000)}
		vals[col("admin")] = gosnmp.SnmpPDU{Type: gosnmp.Integer, Value: 1}
		vals[col("oper")] = gosnmp.SnmpPDU{Type: gosnmp.Integer, Value: map[bool]int{true: 1, false: 2}[i%3 != 2]}
		vals[col("in")] = gosnmp.SnmpPDU{Type: gosnmp.Counter32, Value: uint(1000 * idx)}
		vals[col("out")] = gosnmp.SnmpPDU{Type: gosnmp.Counter32, Value: uint(2000 * idx)}
		vals[col("inerr")] = gosnmp.SnmpPDU{Type: gosnmp.Counter32, Value: uint(0)}
		vals[col("outerr")] = gosnmp.SnmpPDU{Type: gosnmp.Counter32, Value: uint(0)}
		vals[col("name")] = gosnmp.SnmpPDU{Type: gosnmp.OctetString, Value: []byte(nm)}
		vals[col("alias")] = gosnmp.SnmpPDU{Type: gosnmp.OctetString, Value: []byte("")}
	}
	var reqs atomic.Int64
	port := fakeAgentV1(t, vals, 20*time.Millisecond, &reqs)
	c := Client{Timeout: 2 * time.Second}
	cr := Credentials{Version: "1", Port: port, Community: "public"}

	start := time.Now()
	ifs, err := c.Interfaces("127.0.0.1", cr)
	if err != nil {
		t.Fatal(err)
	}
	if len(ifs) != len(names) {
		t.Fatalf("port = %d, mau %d", len(ifs), len(names))
	}
	if ifs[1].Descr != "eth0" || ifs[1].InOctets.Int64() != 2000 || ifs[1].OutOctets.Int64() != 4000 || !ifs[1].OperUp || ifs[2].OperUp || ifs[1].SpeedBps != 100_000_000 {
		t.Fatalf("data port salah: %+v / %+v", ifs[1], ifs[2])
	}
	// 12 port x 22 kolom dibaca satu per satu = 264+ permintaan; bersamaan cukup sekitar 3 x 13.
	if n := reqs.Load(); n > 60 {
		t.Fatalf("permintaan SNMP = %d, terlalu banyak untuk SNMPv1", n)
	}
	t.Logf("Interfaces v1: %d permintaan, %s", reqs.Load(), time.Since(start).Round(time.Millisecond))

	reqs.Store(0)
	total, up, err := c.PortSummary("127.0.0.1", cr)
	if err != nil || total != 12 || up != 8 {
		t.Fatalf("PortSummary = %d/%d, %v", up, total, err)
	}
	if n := reqs.Load(); n > 14 {
		t.Fatalf("PortSummary butuh %d permintaan", n)
	}
}

// Kolom yang sama sekali tidak ada di perangkat (ifXTable di agen v1 lama) tidak boleh menggagalkan pembacaan.
func TestWalkColumnsEndOfMib(t *testing.T) {
	vals := map[string]gosnmp.SnmpPDU{
		ifColumns["descr"] + ".1": {Type: gosnmp.OctetString, Value: []byte("eth0")},
		ifColumns["oper"] + ".1":  {Type: gosnmp.Integer, Value: 1},
	}
	var reqs atomic.Int64
	port := fakeAgentV1(t, vals, 0, &reqs)
	ifs, err := Client{Timeout: 2 * time.Second}.Interfaces("127.0.0.1", Credentials{Version: "1", Port: port, Community: "public"})
	if err != nil || len(ifs) != 1 || ifs[0].Descr != "eth0" || !ifs[0].OperUp {
		t.Fatalf("hasil = %+v, %v", ifs, err)
	}
}
