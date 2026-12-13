<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Setelan baca kamera dari NVR (ISAPI Hikvision, hanya baca). Login memakai profil login kamera,
 * jadi password tidak disimpan di sini dan tidak pernah dikirim ke browser.
 */
class NvrSource extends Model
{
    protected $primaryKey = 'device_id';

    public $incrementing = false;

    protected $fillable = ['device_id', 'profile_id', 'http_port', 'https', 'enabled', 'auto_add', 'add_cctv'];

    protected function casts(): array
    {
        return ['https' => 'boolean', 'enabled' => 'boolean', 'auto_add' => 'boolean', 'add_cctv' => 'boolean', 'last_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CameraProfile::class, 'profile_id');
    }
}
