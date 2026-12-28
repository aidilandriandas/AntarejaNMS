package ipmap

import "testing"

func TestParseMikroTik(t *testing.T) {
	lease := `Flags: X - disabled, R - radius, D - dynamic, B - blocked
 0   ;;; CCTV PIT A
     address=10.24.5.20 mac-address=BC:BA:C2:11:22:33 client-id="1:bc:ba:c2:11:22:33" address-lists="" server=dhcp-cctv dhcp-option="" status=bound host-name=HIKVISION
 1 D address=10.24.5.31 mac-address=aa-bb-cc-dd-ee-01 server=dhcp-cctv status=bound host-name="PC ADMIN 01"
 2 X address=10.24.5.40 mac-address=AA:BB:CC:DD:EE:02 server=dhcp-cctv
 3   address=10.24.5.41 mac-address=AA:BB:CC:DD:EE:03 server=dhcp-cctv comment="AP VIEW POINT" status=waiting
 4 D ;;; inline komentar address=10.24.5.42 mac-address=AA:BB:CC:DD:EE:04 server=x status=bound
`
	got := ParseMikroTik("dhcp", lease)
	if len(got) != 4 {
		t.Fatalf("lease: %d entri %+v", len(got), got)
	}
	if got[0].IP != "10.24.5.20" || got[0].Comment != "CCTV PIT A" || got[0].Name() != "CCTV PIT A" || !got[0].Static || got[0].MAC != "BC:BA:C2:11:22:33" {
		t.Errorf("entri 0: %+v", got[0])
	}
	if got[1].Static || got[1].Name() != "PC ADMIN 01" || got[1].MAC != "AA:BB:CC:DD:EE:01" || got[1].Iface != "dhcp-cctv" {
		t.Errorf("entri 1: %+v", got[1])
	}
	if got[2].Comment != "AP VIEW POINT" || got[2].Status != "waiting" {
		t.Errorf("entri 2: %+v", got[2])
	}
	if got[3].Comment != "inline komentar" || got[3].IP != "10.24.5.42" {
		t.Errorf("entri 3: %+v", got[3])
	}

	arp := `Flags: X - disabled, I - invalid, H - DHCP, D - dynamic, P - published, C - complete
 0 DC address=10.24.0.254 mac-address=00:0C:29:AA:BB:CC interface=ether1-isp published=no
 1  C ;;; NVR GUDANG
      address=10.24.1.9 mac-address=00:0C:29:AA:BB:CD interface=bridge-lan
 2 D  address=10.24.1.77 interface=bridge-lan
`
	a := ParseMikroTik("arp", arp)
	if len(a) != 2 || a[0].Iface != "ether1-isp" || a[0].Static {
		t.Fatalf("arp: %+v", a)
	}
	if a[1].IP != "10.24.1.9" || a[1].Name() != "NVR GUDANG" {
		t.Errorf("arp 1: %+v", a[1])
	}
}

func TestParseForti(t *testing.T) {
	d, err := ParseFortiDHCP([]byte(`{"http_method":"GET","results":[
		{"ip":"10.24.19.50","reserved":false,"mac":"aa:bb:cc:00:11:22","hostname":"LAPTOP-ICT","interface":"port5","status":"leased","type":"ipv4"},
		{"ip":"2001:db8::1","mac":"aa:bb:cc:00:11:23","type":"ipv6"},
		{"ip":"10.24.19.51","reserved":true,"mac":"aa:bb:cc:00:11:24","hostname":"","interface":"port5","type":"ipv4"}],"status":"success"}`))
	if err != nil || len(d) != 2 || d[0].Name() != "LAPTOP-ICT" || d[0].MAC != "AA:BB:CC:00:11:22" || !d[1].Static || d[1].Name() != "" {
		t.Fatalf("dhcp: %v %+v", err, d)
	}
	a, err := ParseFortiARP([]byte(`{"results":[{"ip":"103.88.153.250","age":0,"mac":"00:11:22:33:44:55","interface":"port15"},{"ip":"10.0.0.9","mac":"00:00:00:00:00:00","interface":"x"}]}`))
	if err != nil || len(a) != 1 || a[0].IP != "103.88.153.250" || a[0].Iface != "port15" {
		t.Fatalf("arp: %v %+v", err, a)
	}
	if _, err := ParseFortiDHCP([]byte(`<html>`)); err == nil {
		t.Error("bukan JSON harus galat")
	}
}

func TestParseKVNilaiBerspasi(t *testing.T) {
	kv := parseKV(` 3   address=10.24.10.15 mac-address=A0:C1:C5:7A:52:FD client-id=1:a0:c1:c5:7a:52:fd server=DHCP HP status=waiting comment=SALSHABILLA ADMIN GA - HP host-name=shal`)
	want := map[string]string{"address": "10.24.10.15", "server": "DHCP HP", "status": "waiting", "comment": "SALSHABILLA ADMIN GA - HP", "host-name": "shal"}
	for k, v := range want {
		if kv[k] != v {
			t.Errorf("%s = %q, mau %q", k, kv[k], v)
		}
	}
	kv = parseKV(`0 address=10.24.10.4 comment="HP - HCGA \"lama\"" host-name=Galaxy A13 status=bound`)
	if kv["comment"] != `HP - HCGA "lama"` || kv["host-name"] != "Galaxy A13" || kv["status"] != "bound" {
		t.Errorf("%+v", kv)
	}
	es := ParseMikroTik("dhcp", ` 0   address=10.24.10.14 mac-address=08:10:93:A1:F2:33 server=DHCP HP status=bound comment=HP - HCGA host-name=Galaxy-A07-5G`+"\n")
	if len(es) != 1 || es[0].Comment != "HP - HCGA" || es[0].Iface != "DHCP HP" || es[0].Status != "bound" {
		t.Errorf("%+v", es)
	}
}
