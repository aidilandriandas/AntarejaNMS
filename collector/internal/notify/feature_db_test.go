package notify

import (
	"context"
	"testing"

	"github.com/aidilandriandas/antarejanms/collector/internal/dbtest"
)

func TestFeature(t *testing.T) {
	db := dbtest.Open(t)
	ctx := context.Background()
	if Feature(ctx, db, "ack") {
		t.Fatal("bawaan harus mati")
	}
	dbtest.Exec(t, db, `INSERT INTO settings (key, value) VALUES ('fitur.ack', 'true') ON CONFLICT (key) DO UPDATE SET value = EXCLUDED.value`)
	if !Feature(ctx, db, "ack") {
		t.Fatal("setelah dinyalakan harus hidup")
	}
	if Feature(ctx, db, "runbook") {
		t.Fatal("fitur lain tetap mati")
	}
}
