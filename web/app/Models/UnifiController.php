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
    protected $fillable = ['name', 'url', 'site', 'username', 'verify_tls', 'enabled', 'auto_add', 'site_id', 'device_id'];

    /** Urutan dan nama subsystem dari stat/health controller. */
    public const SUBSYSTEMS = ['wan' => 'WAN', 'www' => 'Internet', 'lan' => 'LAN', 'wlan' => 'WLAN', 'vpn' => 'VPN'];

    protected $hidden = ['password_enc', 'snmp_community_enc'];

    protected function casts(): array
    {
        return ['verify_tls' => 'boolean', 'enabled' => 'boolean', 'auto_add' => 'boolean', 'unifi_os' => 'boolean', 'last_at' => 'datetime',
            'health' => 'array', 'health_at' => 'datetime'];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(UnifiDevice::class, 'controller_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class, 'device_id');
    }

    /** @return list<array{label: string, status: string, tone: string}> subsystem yang dilaporkan controller */
    public function healthList(): array
    {
        $by = collect($this->health ?? [])->mapWithKeys(fn ($h) => [strtolower((string) ($h['subsystem'] ?? '')) => strtolower((string) ($h['status'] ?? ''))]);
        $out = [];
        foreach (self::SUBSYSTEMS as $k => $label) {
            if (! $by->has($k)) {
                continue;
            }
            $st = $by[$k];
            $out[] = ['label' => $label, 'status' => match ($st) { 'ok' => 'baik', 'warning' => 'peringatan', 'error' => 'bermasalah', default => 'tidak diketahui' },
                'tone' => match ($st) { 'ok' => 'ok', 'warning' => 'warn', 'error' => 'crit', default => '' }];
        }

        return $out;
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
