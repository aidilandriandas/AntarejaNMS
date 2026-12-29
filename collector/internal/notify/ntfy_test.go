package notify

import (
	"context"
	"encoding/json"
	"net/http"
	"net/http/httptest"
	"testing"
)

func TestNtfyKirimDanPrioritas(t *testing.T) {
	var got map[string]any
	var auth string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		auth = r.Header.Get("Authorization")
		if r.URL.Path != "/" || r.Method != http.MethodPost {
			w.WriteHeader(http.StatusNotFound)
			return
		}
		_ = json.NewDecoder(r.Body).Decode(&got)
		_, _ = w.Write([]byte(`{"id":"x"}`))
	}))
	defer srv.Close()
	cfg := map[string]string{"server": srv.URL + "/", "topic": "antareja-noc-x7", "token": "tk_rahasia"}
	m := Message{Event: "problem.open", Text: "Radio Pit A down", Items: []Problem{{Severity: "high", Title: "Radio Pit A down"}}}
	if err := (Ntfy{BaseURL: "https://nms.local"}).Send(context.Background(), cfg, m); err != nil {
		t.Fatal(err)
	}
	if got["topic"] != "antareja-noc-x7" || got["priority"] != float64(5) || got["title"] != "Radio Pit A down" || got["click"] != "https://nms.local/problem" || auth != "Bearer tk_rahasia" {
		t.Fatalf("%v %q", got, auth)
	}

	cases := []struct {
		ev, sev, from string
		want          int
	}{
		{"problem.open", "average", "", 4},
		{"problem.open", "warning", "", 3},
		{"problem.open", "average", "average", 5},
		{"problem.open", "high", "disaster", 4},
		{"problem.resolve", "disaster", "", 3},
		{"test", "", "", 5},
	}
	for _, c := range cases {
		if p := NtfyPriority(map[string]string{"urgent_from": c.from}, Message{Event: c.ev, Items: []Problem{{Severity: c.sev}}}); p != c.want {
			t.Errorf("%+v: %d", c, p)
		}
	}

	if err := (Ntfy{}).Send(context.Background(), map[string]string{"server": srv.URL, "topic": "ada spasi"}, m); err == nil {
		t.Fatal("topik tidak valid harus ditolak")
	}
}

func TestNtfyDitolak(t *testing.T) {
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, _ *http.Request) {
		w.WriteHeader(http.StatusForbidden)
		_, _ = w.Write([]byte(`{"code":40301,"error":"forbidden"}`))
	}))
	defer srv.Close()
	err := (Ntfy{}).Send(context.Background(), map[string]string{"server": srv.URL, "topic": "noc"}, Message{Event: "test", Text: "uji"})
	if err == nil {
		t.Fatal("harus galat")
	}
}
