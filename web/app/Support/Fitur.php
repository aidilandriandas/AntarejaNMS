<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Fitur opsional yang bisa dimatikan di Sistem (settings "fitur.<nama>"). Bawaan mati: ANTAREJA dipakai untuk
 * memantau saja, tanpa alur ACK, dampak, runbook, VLAN & STP, flow, versi & jam, dan jadwal piket. Collector membaca saklar yang sama (notify.Feature).
 */
class Fitur
{
    public const LIST = [
        'ack' => ['ACK problem', 'Tombol ACK di Problem dan Telegram, status belum ACK, dan eskalasi berhenti saat di-ACK.'],
        'dampak' => ['Dampak', 'Menu Dampak, simulasi bila perangkat mati, dan baris dampak di problem dan notifikasi.'],
        'runbook' => ['Runbook', 'Menu Runbook, langkah penanganan di halaman perangkat, problem, dan notifikasi.'],
        'vlan' => ['VLAN & STP', 'Menu VLAN & STP: VLAN per switch, port akses, root bridge, port terblokir.'],
        'flow' => ['Flow trafik', 'Menu Flow trafik dari NetFlow/sFlow/IPFIX (biasanya hanya MikroTik yang mengirim).'],
        'versi' => ['Versi & jam', 'Menu Versi & jam: firmware per model dan jam perangkat yang meleset.'],
        'dashboard' => ['Dashboard', 'Menu Dashboard berisi tombol ke web lain (Grafana, aplikasi tiket, portal vendor) dan ke Command Center.'],
        'cc' => ['Command Center', 'Layar video wall tambang: status area, peta, CCTV bergantian, info blasting dan K3. Dibuka dari Dashboard, atau dari menu bila Dashboard mati.'],
        'insiden' => ['Insiden', 'Menu Insiden dan Insiden bulanan, pengelompokan problem jadi insiden otomatis, dan tombol Buat insiden di Problem.'],
        'rak' => ['Rak & kabel', 'Menu Rak & kabel: gambar rak per U, patch panel, catatan kabel port ke port, dan lacak jalur. Posisi rak dan kabel juga tampil di halaman perangkat.'],
        'piket' => ['Jadwal piket', 'Menu Jadwal piket, widget Piket di Ringkasan, dan pilihan kanal "kirim ke yang sedang piket".'],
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
