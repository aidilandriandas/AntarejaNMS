<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Info operasional di layar Command Center (blasting, cuaca, jalan, K3, informasi). */
class CcNotice extends Model
{
    protected $table = 'cc_notices';

    /** jenis => [label, ikon] */
    public const KINDS = [
        'blasting' => ['Blasting', 'alert'], 'cuaca' => ['Cuaca', 'wave'], 'jalan' => ['Kondisi jalan', 'map-pin'],
        'k3' => ['K3', 'shield'], 'info' => ['Informasi', 'info'],
    ];

    public const LEVELS = ['info' => ['Biasa', 'info'], 'warn' => ['Waspada', 'warn'], 'crit' => ['Bahaya', 'crit']];

    protected $fillable = ['kind', 'level', 'title', 'detail', 'site_id', 'starts_at', 'ends_at', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Yang tampil di layar: sedang berlaku, atau mulai dalam 24 jam ke depan. */
    public function scopeOnScreen(Builder $q): Builder
    {
        return $q->where('starts_at', '<=', now()->addDay())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? $this->kind;
    }

    public function levelLabel(): string
    {
        return self::LEVELS[$this->level][0] ?? $this->level;
    }

    public function levelTone(): string
    {
        return self::LEVELS[$this->level][1] ?? 'info';
    }

    /** aktif, akan (belum mulai), atau selesai */
    public function phase(): string
    {
        return match (true) {
            $this->ends_at && $this->ends_at->lte(now()) => 'done',
            $this->starts_at->gt(now()) => 'soon',
            default => 'active',
        };
    }
}
