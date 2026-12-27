package ipmap

import "testing"

func TestParseRate(t *testing.T) {
	for in, want := range map[string]int64{"10M": 10_000_000, "512k": 512_000, "1.5M": 1_500_000, "1G": 1_000_000_000, "0": 0, "": 0, "x": 0, "64000": 64000} {
		if got := ParseRate(in); got != want {
			t.Errorf("%q = %d, mau %d", in, got, want)
		}
	}
}

func TestParseQueues(t *testing.T) {
	out := "Flags: X - disabled, I - invalid; D - dynamic \r\n" +
		" 0    name=\"WIFI TAMU\" target=10.24.50.0/24 parent=none packet-marks=\"\" priority=8/8 queue=pcq-upload-default/pcq-download-default limit-at=0/0 max-limit=20M/50M burst-limit=0/0\r\n" +
		" ;;; PC admin\r\n" +
		" 1 X  name=\"pc-admin\" target=10.24.5.31/32,10.24.5.32/32 parent=none queue=default-small/default-small limit-at=1M/2M max-limit=5M/10M\r\n" +
		" 2  D name=\"<hotspot-user1>\" target=10.24.60.9/32 parent=none queue=default-small/default-small limit-at=0/0 max-limit=1M/2M\r\n" +
		"rusak tanpa nama\r\n"
	q := ParseQueues(out)
	if len(q) != 3 {
		t.Fatalf("jumlah %d: %+v", len(q), q)
	}
	if q[0].Name != "WIFI TAMU" || q[0].Target != "10.24.50.0/24" || q[0].MaxUp != 20e6 || q[0].MaxDown != 50e6 || q[0].Parent != "" || q[0].Kind != "pcq-upload-default/pcq-download-default" {
		t.Errorf("queue 0: %+v", q[0])
	}
	if !q[1].Disabled || q[1].Comment != "PC admin" || q[1].LimitUp != 1e6 || q[1].LimitDown != 2e6 || q[1].Target != "10.24.5.31/32,10.24.5.32/32" {
		t.Errorf("queue 1: %+v", q[1])
	}
	if !q[2].Dynamic || q[2].Disabled {
		t.Errorf("queue 2: %+v", q[2])
	}
}
