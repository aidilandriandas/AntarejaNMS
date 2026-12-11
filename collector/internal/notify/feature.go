package notify

import (
	"context"

	"github.com/jackc/pgx/v5/pgxpool"
)

// Feature membaca saklar fitur opsional dari pengaturan web (settings "fitur.<nama>", JSON boolean).
// Fitur ACK, dampak, dan runbook mati bila belum pernah dinyalakan: ANTAREJA dipakai sebagai alat pantau saja.
func Feature(ctx context.Context, db *pgxpool.Pool, name string) bool {
	var on bool
	if err := db.QueryRow(ctx, `SELECT COALESCE((SELECT value::text::boolean FROM settings WHERE key = 'fitur.' || $1), false)`, name).Scan(&on); err != nil {
		return false
	}
	return on
}
