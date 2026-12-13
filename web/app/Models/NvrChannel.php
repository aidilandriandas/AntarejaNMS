<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Satu kamera (channel IP) di NVR, hasil baca collector. */
class NvrChannel extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['online' => 'boolean', 'state_since' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function camera(): BelongsTo
    {
        return $this->belongsTo(Camera::class);
    }
}
