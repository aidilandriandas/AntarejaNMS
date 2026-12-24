<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Perangkat UniFi seperti yang dilaporkan controller. Ditulis collector, web hanya membaca. */
class UnifiDevice extends Model
{
    /** Kode status dari controller => [label, nada badge]. */
    public const STATES = [
        0 => ['Terputus', 'crit'], 1 => ['Tersambung', 'ok'], 2 => ['Menunggu adopsi', 'warn'], 3 => ['Firmware tidak cocok', 'warn'],
        4 => ['Sedang upgrade', 'info'], 5 => ['Provisioning', 'info'], 6 => ['Heartbeat terlewat', 'crit'], 7 => ['Sedang diadopsi', 'info'],
        8 => ['Sedang dihapus', 'warn'], 9 => ['Galat inform', 'crit'], 10 => ['Adopsi gagal', 'warn'], 11 => ['Terisolasi', 'crit'],
    ];

    /** Status yang berarti perangkat tidak melapor ke controller (sama dengan collector). */
    public const OFFLINE = [0, 6, 9, 11];

    public const TYPES = ['uap' => 'Access point', 'usw' => 'Switch', 'ugw' => 'Gateway', 'udm' => 'Dream Machine', 'uxg' => 'Gateway',
        'ucg' => 'Cloud Gateway', 'ubb' => 'Bridge', 'uck' => 'Cloud Key', 'usp' => 'SmartPower', 'uph' => 'Telepon', 'uas' => 'Server aplikasi'];

    protected function casts(): array
    {
        return ['adopted' => 'boolean', 'disabled' => 'boolean', 'upgradable' => 'boolean', 'last_seen' => 'datetime', 'state_since' => 'datetime', 'updated_at' => 'datetime'];
    }

    public function controller(): BelongsTo
    {
        return $this->belongsTo(UnifiController::class, 'controller_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function offline(): bool
    {
        return in_array((int) $this->state, self::OFFLINE, true);
    }

    public function stateLabel(): string
    {
        if ($this->disabled) {
            return 'Dinonaktifkan';
        }

        return self::STATES[$this->state][0] ?? 'Status ' . $this->state;
    }

    public function stateTone(): string
    {
        return $this->disabled ? '' : (self::STATES[$this->state][1] ?? '');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? (string) $this->type;
    }
}
