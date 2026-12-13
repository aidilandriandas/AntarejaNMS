package problems

import (
	"testing"
	"time"
)

func TestCheckConds(t *testing.T) {
	now := time.Now()
	ms, slow, warn := 900.0, 500, 14
	soon, past := now.Add(5*24*time.Hour), now.Add(-time.Hour)
	devs := []Device{{ID: 1, Name: "srv-fms", Status: "up"}, {ID: 2, Name: "srv-dns", Status: "up", InMaintenance: "ganti disk"},
		{ID: 3, Name: "core", Status: "down"}, {ID: 4, Name: "srv-cctv", Status: "up", ParentID: 3}}
	list := []Check{
		{ID: 10, DeviceID: 1, Name: "Web FMS", Severity: "high", Status: "down", LastError: "kode HTTP 503"},
		{ID: 11, DeviceID: 1, Name: "API FMS", Severity: "high", Status: "slow", LastMS: &ms, SlowMS: &slow},
		{ID: 12, DeviceID: 2, Name: "DNS", Severity: "average", Status: "down"},
		{ID: 13, DeviceID: 4, Name: "VMS", Severity: "high", Status: "down"},
		{ID: 14, DeviceID: 1, Name: "Portal", Severity: "high", Status: "up", CertExp: &soon, CertWarn: &warn},
		{ID: 15, DeviceID: 1, Name: "Lama", Severity: "high", Status: "up", CertExp: &past, CertWarn: &warn},
		{ID: 16, DeviceID: 99, Name: "Hilang", Severity: "high", Status: "down"},
	}
	got := map[string]Cond{}
	for _, c := range CheckConds(list, devs, now) {
		got[c.Sensor] = c
	}
	if len(got) != 6 {
		t.Fatalf("6 kondisi (perangkat nonaktif dilewati), dapat %d: %v", len(got), got)
	}
	if c := got["chk:10"]; c.Severity != "high" || c.Suppressed != "" || c.Detail != "kode HTTP 503" || c.Kind != "check" {
		t.Errorf("cek down: %+v", c)
	}
	if c := got["chk:11"]; c.Severity != "warning" || c.Detail != "900 ms, ambang 500 ms" {
		t.Errorf("cek lambat: %+v", c)
	}
	if got["chk:12"].Suppressed != "maintenance" || got["chk:13"].Suppressed != "parent" {
		t.Errorf("maintenance dan induk down menekan notifikasi: %+v %+v", got["chk:12"], got["chk:13"])
	}
	if c := got["chk:14:cert"]; c.Severity != "warning" {
		t.Errorf("sertifikat 5 hari lagi: %+v", c)
	}
	if c := got["chk:15:cert"]; c.Severity != "average" {
		t.Errorf("sertifikat sudah habis: %+v", c)
	}
}

func TestUnifiConds(t *testing.T) {
	devs := []Device{{ID: 1, Name: "AP-1", Status: "up"}, {ID: 2, Name: "AP-2", Status: "down"}, {ID: 3, Name: "AP-3", Status: "up", InMaintenance: "ganti tiang"}}
	list := []Unifi{{DeviceID: 1, MAC: "aa", StateLabel: "terputus"}, {DeviceID: 2, MAC: "bb", StateLabel: "terputus"}, {DeviceID: 3, MAC: "cc", StateLabel: "terputus"}, {DeviceID: 9, MAC: "dd"}}
	cs := UnifiConds(list, devs)
	if len(cs) != 3 {
		t.Fatalf("%d kondisi", len(cs))
	}
	if cs[0].Suppressed != "" || cs[0].Kind != "unifi" || cs[0].Sensor != "unifi:aa" || cs[0].Title != "AP-1: terputus di UniFi Controller" {
		t.Fatalf("%+v", cs[0])
	}
	if cs[1].Suppressed != "parent" || cs[2].Suppressed != "maintenance" {
		t.Fatalf("%+v %+v", cs[1], cs[2])
	}
}

func TestNvrConds(t *testing.T) {
	devs := []Device{{ID: 1, Name: "NVR-1", Status: "up"}, {ID: 2, Name: "CAM-A", Status: "up"}, {ID: 3, Name: "CAM-B", Status: "down"},
		{ID: 4, Name: "NVR-2", Status: "down"}, {ID: 5, Name: "CAM-C", Status: "up"}}
	two, three, five := int64(2), int64(3), int64(5)
	list := []NvrChannel{
		{NvrID: 1, NvrName: "NVR-1", Channel: 1, Name: "CAM-A", DeviceID: &two},
		{NvrID: 1, NvrName: "NVR-1", Channel: 2, Name: "CAM-B", DeviceID: &three},
		{NvrID: 1, NvrName: "NVR-1", Channel: 3, Name: "Gudang"},
		{NvrID: 4, NvrName: "NVR-2", Channel: 1, Name: "CAM-C", DeviceID: &five},
	}
	cs := NvrConds(list, devs)
	if len(cs) != 4 {
		t.Fatalf("%d kondisi", len(cs))
	}
	if cs[0].DeviceID != 2 || cs[0].Kind != "nvr" || cs[0].Sensor != "nvr:1:1" || cs[0].Suppressed != "" || cs[0].Title != "CAM-A: terputus dari NVR NVR-1" {
		t.Fatalf("%+v", cs[0])
	}
	if cs[1].Suppressed != "parent" {
		t.Fatalf("kamera down harus diredam: %+v", cs[1])
	}
	if cs[2].DeviceID != 1 || cs[2].Suppressed != "" {
		t.Fatalf("channel tanpa perangkat dicatat di NVR: %+v", cs[2])
	}
	if cs[3].Suppressed != "parent" {
		t.Fatalf("NVR down harus meredam: %+v", cs[3])
	}
}
