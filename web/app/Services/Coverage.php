<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Perkiraan radius coverage AP dari sinyal klien UniFi (model redaman log-jarak):
 *   sinyal(d) = P1M - 10 * n * log10(d), d dalam meter
 * Klien dengan sinyal lemah dianggap berada di tepi jangkauan, jadi d = 10^((P1M - sinyal_lemah) / (10 * n)).
 * Hasilnya perkiraan kasar: AP tidak tahu posisi klien, dan daya pancar HP lebih kecil dari AP.
 */
class Coverage
{
    /** Sinyal pada jarak 1 meter (dBm), angka umum untuk AP dalam ruangan. */
    public const P1M = -30;

    /** Eksponen redaman: makin besar makin cepat sinyal melemah (tembok, rak, alat berat). */
    public const ENV = [
        'indoor' => ['Dalam gedung', 3.0],
        'outdoor' => ['Area terbuka (pit, hauling)', 2.2],
    ];

    /** Jendela data dan jumlah pembacaan minimal supaya angka tidak naik turun. */
    public const DAYS = 3;

    public const MIN_SAMPLES = 6;

    public static function radius(float $weakDbm, ?string $env): int
    {
        $n = self::ENV[$env ?? 'indoor'][1] ?? self::ENV['indoor'][1];
        $d = 10 ** ((self::P1M - $weakDbm) / (10 * $n));

        return (int) max(5, min(1500, round($d / 5) * 5));
    }

    /**
     * Sinyal klien lemah per perangkat ANTAREJA selama DAYS hari terakhir: persentil 10 dari nilai lemah tiap
     * pembacaan, supaya satu jam sepi (klien dekat semua) atau satu klien aneh tidak menentukan.
     *
     * @return Collection<int, object{device_id:int, weak:float, samples:int, clients:int}>
     */
    public static function signals(): Collection
    {
        return collect(DB::select('SELECT u.device_id, percentile_cont(0.1) WITHIN GROUP (ORDER BY s.weak_dbm) AS weak,
                count(*) AS samples, max(s.clients) AS clients
            FROM unifi_devices u JOIN unifi_ap_signal s ON s.controller_id = u.controller_id AND s.ap_mac = u.mac
            WHERE u.device_id IS NOT NULL AND s.at > now() - make_interval(days => ?)
            GROUP BY u.device_id HAVING count(*) >= ?', [self::DAYS, self::MIN_SAMPLES]))->keyBy('device_id');
    }
}
