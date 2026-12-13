package snmp

import (
	"net"
	"strings"
	"testing"
	"time"

	"github.com/gosnmp/gosnmp"
)

// fakeAgent menjawab GET SNMPv2c dari peta OID; OID lain dijawab noSuchObject (seperti kamera Hikvision).
func fakeAgent(t *testing.T, vals map[string]gosnmp.SnmpPDU) int {
	t.Helper()
	conn, err := net.ListenPacket("udp", "127.0.0.1:0")
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { conn.Close() })
	dec := &gosnmp.GoSNMP{Version: gosnmp.Version2c, Community: "snmpPub"}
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
			resp := &gosnmp.SnmpPacket{Version: gosnmp.Version2c, Community: req.Community, PDUType: gosnmp.GetResponse,
				RequestID: req.RequestID, MsgID: req.MsgID}
			for _, v := range req.Variables {
				if r, ok := vals[v.Name]; ok {
					r.Name = v.Name
					resp.Variables = append(resp.Variables, r)
				} else {
					resp.Variables = append(resp.Variables, gosnmp.SnmpPDU{Name: v.Name, Type: gosnmp.NoSuchObject})
				}
			}
			out, err := resp.MarshalMsg()
			if err == nil {
				_, _ = conn.WriteTo(out, addr)
			}
		}
	}()
	return conn.LocalAddr().(*net.UDPAddr).Port
}

func TestHikvisionWithoutSystemGroup(t *testing.T) {
	now := time.Now().UTC().Add(8 * time.Hour).Add(42 * time.Second) // jam lokal WITA, kamera maju 42 detik
	port := fakeAgent(t, map[string]gosnmp.SnmpPDU{
		oidHikDeviceType:  {Type: gosnmp.OctetString, Value: []byte("DS-2CD1143G2-LIU")},
		oidHikSoftwVer:    {Type: gosnmp.OctetString, Value: []byte("V5.8.41 build 260401")},
		oidHikManufacture: {Type: gosnmp.OctetString, Value: []byte("Hikvision")},
		oidHikSysTime:     {Type: gosnmp.OctetString, Value: []byte(now.Format("2006-01-02 15:04:05"))},
	})
	c := Client{Timeout: 2 * time.Second}
	cr := Credentials{Version: "2c", Port: port, Community: "snmpPub"}
	sys, err := c.System("127.0.0.1", cr)
	if err != nil {
		t.Fatalf("System: %v", err)
	}
	if !sys.NoUptime || sys.ObjectID != HikvisionPrefix || !strings.Contains(sys.Descr, "DS-2CD1143G2-LIU") || !strings.Contains(sys.Descr, "V5.8.41") {
		t.Fatalf("sys = %+v", sys)
	}
	inv, err := c.Inventory("127.0.0.1", cr, sys.Descr, sys.ObjectID)
	if err != nil || inv.Version != "V5.8.41 build 260401" || inv.Model != "DS-2CD1143G2-LIU" {
		t.Fatalf("inventory = %+v, %v", inv, err)
	}
	clk, err := c.Clock("127.0.0.1", cr)
	if err != nil || clk.HasTZ || clk.SkewSec < 40 || clk.SkewSec > 45 {
		t.Fatalf("clock = %+v, %v", clk, err)
	}
}

func TestNoSystemGroupStillErrors(t *testing.T) {
	port := fakeAgent(t, map[string]gosnmp.SnmpPDU{})
	_, err := Client{Timeout: 2 * time.Second}.System("127.0.0.1", Credentials{Version: "2c", Port: port, Community: "snmpPub"})
	if err == nil || !strings.Contains(err.Error(), "grup system tidak tersedia") {
		t.Fatalf("err = %v", err)
	}
}
