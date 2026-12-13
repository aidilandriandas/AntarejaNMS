<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/**
 * UniFi Network Controller yang dibaca collector (hanya baca, lewat akun khusus ANTAREJA).
 * Password disimpan terenkripsi dan tidak pernah dikirim ke browser.
 */
class UnifiController extends Model
{
    protected $fillable = ['name', 'url', 'site', 'username', 'verify_tls', 'enabled', 'auto_add', 'site_id'];

    protected $hidden = ['password_enc', 'snmp_community_enc'];

    protected function casts(): array
    {
        return ['verify_tls' => 'boolean', 'enabled' => 'boolean', 'auto_add' => 'boolean', 'unifi_os' => 'boolean', 'last_at' => 'datetime'];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UnifiDevice::class, 'controller_id');
    }

    public function antarejaSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    /** Kosong = biarkan password lama. */
    public function setPassword(?string $plain): void
    {
        if ($plain !== null && $plain !== '') {
            $this->password_enc = Crypt::encryptString($plain);
        }
    }

    /** Community SNMP v2c untuk perangkat yang ditambahkan otomatis. Kosong = biarkan yang lama. */
    public function setSnmpCommunity(?string $plain): void
    {
        if ($plain !== null && $plain !== '') {
            $this->snmp_community_enc = Crypt::encryptString($plain);
        }
    }

    public function kindLabel(): ?string
    {
        return $this->unifi_os === null ? null : ($this->unifi_os ? 'UniFi OS' : 'UniFi Network (software)');
    }
}
