<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu pekerjaan tim yang dilacak (bukan perintah ke perangkat). */
class Job extends Model
{
    protected $table = 'jobs';

    public const STATUSES = [
        'pending' => ['Pending', 'info'],
        'progress' => ['Dikerjakan', 'warn'],
        'waiting' => ['Menunggu', 'warn'],
        'done' => ['Selesai', 'ok'],
        'cancelled' => ['Batal', ''],
    ];

    public const OPEN = ['pending', 'progress', 'waiting'];

    public const PRIORITIES = [
        'urgent' => ['Urgent', 'crit'],
        'high' => ['Tinggi', 'warn'],
        'normal' => ['Normal', 'info'],
        'low' => ['Rendah', ''],
    ];

    protected $fillable = ['title', 'description', 'status', 'priority', 'progress', 'waiting_for', 'assignee_id', 'site_id', 'device_id', 'due_date', 'created_by'];

    protected function casts(): array
    {
        return ['due_date' => 'date', 'started_at' => 'datetime', 'done_at' => 'datetime', 'progress' => 'integer'];
    }

    public function notes(): HasMany
    {
        return $this->hasMany(JobNote::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    public function scopeOverdue(Builder $q): Builder
    {
        return $q->open()->whereNotNull('due_date')->whereDate('due_date', '<', today());
    }

    /** Urutan kerja: lewat tenggat dulu, lalu prioritas, lalu tenggat terdekat. */
    public function scopeTriage(Builder $q): Builder
    {
        return $q->orderByRaw("CASE WHEN status IN ('pending','progress','waiting') AND due_date < CURRENT_DATE THEN 0 ELSE 1 END")
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderByRaw('due_date IS NULL, due_date')->orderByDesc('updated_at');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0] ?? $this->status;
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status][1] ?? '';
    }

    public function priorityLabel(): string
    {
        return self::PRIORITIES[$this->priority][0] ?? $this->priority;
    }

    public function priorityTone(): string
    {
        return self::PRIORITIES[$this->priority][1] ?? '';
    }

    /** Teks tenggat yang mudah dibaca, plus nada warnanya. */
    public function dueInfo(): ?array
    {
        if (! $this->due_date) {
            return null;
        }
        $label = $this->due_date->translatedFormat('d M Y');
        if (! $this->isOpen()) {
            return [$label, ''];
        }
        $days = (int) today()->diffInDays($this->due_date, false);

        return match (true) {
            $days < 0 => ['lewat ' . abs($days) . ' hari (' . $label . ')', 'crit'],
            $days === 0 => ['hari ini', 'warn'],
            $days === 1 => ['besok', 'warn'],
            $days <= 3 => [$days . ' hari lagi', 'warn'],
            default => [$label, ''],
        };
    }
}
