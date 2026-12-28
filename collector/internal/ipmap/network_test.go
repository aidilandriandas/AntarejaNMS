package ipmap

import "testing"

func TestParseAddresses(t *testing.T) {
	out := "Flags: X - DISABLED, I - INVALID, D - DYNAMIC\n" +
		" 0   ;;; Office\n     address=10.24.5.1/24 network=10.24.5.0 interface=vlan5 actual-interface=vlan5\n" +
		" 1   ;;; CCTV address=10.24.29.1/24 network=10.24.29.0 interface=vlan29\n" +
		" 2 X address=10.24.60.1/24 network=10.24.60.0 interface=ether9\n" +
		" 3 I address=10.24.70.1/24 network=10.24.70.0 interface=ether10\n" +
		" 4 D address=100.64.1.10/30 network=100.64.1.8 interface=ether1\n" +
		" 5   address=10.24.5.2/24 network=10.24.5.0 interface=vlan5\n" +
		" 6   address=127.0.0.1/8 network=127.0.0.0 interface=lo\n" +
		" 7   address=10.9.9.9/32 network=10.9.9.9 interface=lo1\n"
	ns := ParseAddresses(out, ParseVlans(" 0 R name=vlan5 vlan-id=5 interface=bridge\n 1 R name=\"vlan29\" vlan-id=29 interface=bridge\n"))
	if len(ns) != 4 {
		t.Fatalf("jumlah %d: %+v", len(ns), ns)
	}
	if n := ns[0]; n.CIDR != "10.24.5.0/24" || n.Gateway != "10.24.5.1" || n.Comment != "Office" || n.VLAN != 5 || n.Dynamic {
		t.Errorf("office %+v", n)
	}
	if n := ns[1]; n.Comment != "CCTV" || n.VLAN != 29 {
		t.Errorf("cctv %+v", n)
	}
	if n := ns[2]; n.CIDR != "10.24.60.0/24" || !n.Disabled {
		t.Errorf("nonaktif %+v", n)
	}
	if n := ns[3]; n.CIDR != "100.64.1.8/30" || !n.Dynamic || n.VLAN != 0 {
		t.Errorf("wan %+v", n)
	}
}

func TestParseFortiInterfaces(t *testing.T) {
	body := []byte(`{"results":[{"name":"port1","ip":"203.0.113.2 255.255.255.248","mode":"static","alias":"WAN ISP"},
		{"name":"internal","ip":"10.24.0.1 255.255.0.0","mode":"static","description":"LAN"},
		{"name":"vl50","ip":"10.24.50.1 255.255.255.0","vlanid":50,"status":"up"},
		{"name":"port9","ip":"0.0.0.0 0.0.0.0"},
		{"name":"wan2","ip":"100.64.0.5 255.255.255.252","mode":"dhcp"}]}`)
	ns, err := ParseFortiInterfaces(body)
	if err != nil || len(ns) != 4 {
		t.Fatalf("%v %+v", err, ns)
	}
	if ns[0].CIDR != "203.0.113.0/29" || ns[0].Comment != "WAN ISP" || ns[1].CIDR != "10.24.0.0/16" || ns[1].Comment != "LAN" {
		t.Errorf("%+v", ns[:2])
	}
	if ns[2].VLAN != 50 || ns[2].Gateway != "10.24.50.1" || !ns[3].Dynamic {
		t.Errorf("%+v", ns[2:])
	}
}
