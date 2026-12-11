<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Fitur opsional yang bisa dimatikan di Sistem (settings "fitur.<nama>"). Bawaan mati: ANTAREJA dipakai untuk
 * memantau saja, tanpa alur ACK, halaman dampak, dan runbook. Collector membaca saklar yang sama (notify.Feature).
 */
class Fitur
{
    public const LIST = [
        'ack' => ['ACK problem', 'Tombol ACK di Problem dan Telegram, status belum ACK, dan eskalasi berhenti saat di-ACK.'],
        'dampak' => ['Dampak', 'Menu Dampak, simulasi bila perangkat mati, dan baris dampak di problem dan notifikasi.'],
        'runbook' => ['Runbook', 'Menu Runbook, langkah penanganan di halaman perangkat, problem, dan notifikasi.'],
    ];

    private static array $cache = [];

    /** Untuk tes: paksa nilai saklar tanpa membaca database. */
    public static ?array $force = null;

    public static function on(string $name): bool
    {
        if (self::$force !== null && array_key_exists($name, self::$force)) {
            return (bool) self::$force[$name];
        }

        return self::$cache[$name] ??= (bool) Setting::get("fitur.{$name}", false);
    }

    public static function ack(): bool
    {
        return self::on('ack');
    }

    public static function dampak(): bool
    {
        return self::on('dampak');
    }

    public static function runbook(): bool
    {
        return self::on('runbook');
    }

    public static function forget(): void
    {
        self::$cache = [];
    }
}
