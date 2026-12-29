package notify

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net/http"
	"regexp"
	"strings"
)

// Ntfy mengirim push ke aplikasi ntfy (server ntfy.sh atau server ntfy sendiri), memakai format terbitan JSON:
// POST ke akar server dengan {"topic","title","message","priority","tags","click"}.
// Problem dengan severity >= urgent_from dikirim prioritas 5 (urgent): di HP muncul di atas layar dengan getar panjang.
type Ntfy struct{ BaseURL string }

var reTopic = regexp.MustCompile(`^[A-Za-z0-9_-]{1,64}$`)

var sevRank = map[string]int{"info": 0, "warning": 1, "average": 2, "high": 3, "disaster": 4}

// NtfyPriority prioritas ntfy (1 sampai 5) untuk satu pesan.
func NtfyPriority(cfg map[string]string, m Message) int {
	switch m.Event {
	case "test":
		return 5 // uji harus terdengar seperti alarm sungguhan
	case "problem.resolve":
		return 3
	}
	top := -1
	for _, p := range m.Items {
		if r, ok := sevRank[p.Severity]; ok && r > top {
			top = r
		}
	}
	from, ok := sevRank[cfg["urgent_from"]]
	if !ok {
		from = sevRank["high"]
	}
	switch {
	case top >= from:
		return 5
	case top >= sevRank["average"]:
		return 4
	}
	return 3
}

func (n Ntfy) Send(ctx context.Context, cfg map[string]string, m Message) error {
	server := strings.TrimRight(strings.TrimSpace(cfg["server"]), "/")
	if server == "" {
		server = "https://ntfy.sh"
	}
	if !strings.HasPrefix(server, "https://") && !strings.HasPrefix(server, "http://") {
		return errors.New("alamat server ntfy harus diawali http:// atau https://")
	}
	topic := strings.TrimSpace(cfg["topic"])
	if !reTopic.MatchString(topic) {
		return errors.New("nama topik ntfy hanya boleh huruf, angka, - dan _")
	}
	prio := NtfyPriority(cfg, m)
	tags := []string{"warning"}
	switch {
	case m.Event == "problem.resolve":
		tags = []string{"white_check_mark"}
	case prio == 5:
		tags = []string{"rotating_light"}
	}
	title := m.Subject
	if title == "" && len(m.Items) == 1 {
		title = m.Items[0].Title
	}
	if title == "" {
		title = "ANTAREJA NMS"
	}
	payload := map[string]any{"topic": topic, "title": truncate(title, 200), "message": truncate(m.Text, 3500), "priority": prio, "tags": tags}
	if n.BaseURL != "" {
		payload["click"] = n.BaseURL + "/problem"
	}
	body, _ := json.Marshal(payload)
	req, err := http.NewRequestWithContext(ctx, http.MethodPost, server+"/", bytes.NewReader(body))
	if err != nil {
		return errors.New("alamat server ntfy tidak valid")
	}
	req.Header.Set("Content-Type", "application/json")
	req.Header.Set("User-Agent", "ANTAREJA-NMS")
	if tok := strings.TrimSpace(cfg["token"]); tok != "" {
		req.Header.Set("Authorization", "Bearer "+tok)
	}
	resp, err := httpClient.Do(req)
	if err != nil {
		return fmt.Errorf("server ntfy tidak terjangkau: %w", err)
	}
	defer resp.Body.Close()
	if resp.StatusCode/100 != 2 {
		var r struct {
			Error string `json:"error"`
		}
		_ = json.NewDecoder(io.LimitReader(resp.Body, 4096)).Decode(&r)
		switch resp.StatusCode {
		case http.StatusUnauthorized, http.StatusForbidden:
			return fmt.Errorf("server ntfy menolak (%d): topik dilindungi, isi token akses yang punya izin tulis", resp.StatusCode)
		case http.StatusTooManyRequests:
			return errors.New("server ntfy membatasi jumlah kiriman (429), coba lagi nanti atau pakai server ntfy sendiri")
		}
		return fmt.Errorf("server ntfy menjawab %d: %s", resp.StatusCode, r.Error)
	}
	return nil
}
