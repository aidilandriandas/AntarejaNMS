<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Manajemen bandwidth: pemakaian per IP dari flow, queue yang terbaca dari router, paket batas yang dirancang
 * engineer, saran, dan skrip RouterOS siap salin. ANTAREJA tidak mengirim skrip ke router: engineer yang menjalankannya.
 */
class Bandwidth
{
    public const MODES = ['pcq' => 'Bagi rata per pengguna (PCQ)', 'shared' => 'Satu batas bersama'];

    /** Paket siap pakai: [label, mode, total turun, total naik, per user turun, per user naik] dalam kbps. */
    public const PRESETS = [
        'tamu' => ['WiFi tamu', 'pcq', 0, 0, 2000, 1000],
        'karyawan' => ['WiFi karyawan', 'pcq', 0, 0, 5000, 2000],
        'kantor' => ['Office', 'pcq', 0, 0, 10000, 5000],
    ];

    /** Pola nama atau peran subnet yang dianggap WiFi. */
    public const WIFI = '/wi-?fi|wlan|tamu|guest|hotspot/i';

    /** kbps ke format RouterOS: 2000 jadi 2M, 512 jadi 512k, 0 jadi 0 (tanpa batas). */
    public static function rate(int $kbps): string
    {
        if ($kbps <= 0) {
            return '0';
        }

        return $kbps % 1000 === 0 ? intdiv($kbps, 1000) . 'M' : $kbps . 'k';
    }

    /** bit/s ke teks Mbps untuk tampilan. */
    public static function mbps(float|int|null $bps): string
    {
        if (! $bps) {
            return 'tanpa batas';
        }

        return $bps >= 1e9 ? rtrim(rtrim(number_format($bps / 1e9, 2, ',', '.'), '0'), ',') . ' Gbps'
            : rtrim(rtrim(number_format($bps / 1e6, 1, ',', '.'), '0'), ',') . ' Mbps';
    }

    public static function bytes(float|int $b): string
    {
        foreach (['TB' => 1e12, 'GB' => 1e9, 'MB' => 1e6, 'KB' => 1e3] as $u => $d) {
            if ($b >= $d) {
                return number_format($b / $d, 1, ',', '.') . ' ' . $u;
            }
        }

        return (int) $b . ' B';
    }

    /** Daftar target "10.0.0.0/24,10.0.1.5" menjadi [[lo, hi], ...]. */
    public static function ranges(string $targets): array
    {
        $out = [];
        foreach (preg_split('/\s*,\s*/', trim($targets)) as $t) {
            if (! preg_match('/^(\d{1,3}(?:\.\d{1,3}){3})(?:\/(\d{1,2}))?$/', $t, $m) || ($ip = ip2long($m[1])) === false) {
                continue;
            }
            $bits = isset($m[2]) ? min(32, (int) $m[2]) : 32;
            $lo = $ip & ($bits ? (-1 << (32 - $bits)) & 0xFFFFFFFF : 0);
            $out[] = [$lo, $lo + 2 ** (32 - $bits) - 1];
        }

        return $out;
    }

    /** Apakah alamat atau subnet $what sepenuhnya di dalam salah satu target. */
    public static function covers(array $ranges, string $what): bool
    {
        foreach (self::ranges($what) as [$lo, $hi]) {
            foreach ($ranges as [$a, $b]) {
                if ($lo >= $a && $hi <= $b) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Pemakaian per IP LAN 24 jam dari flow (hanya catatan ingress, supaya tidak terhitung dua kali). */
    public static function usage(int $hours = 24, int $limit = 25): Collection
    {
        return collect(DB::select(<<<'SQL'
            SELECT host(x.ip) AS ip, sum(x.down) AS down, sum(x.up) AS up, sum(x.down + x.up) AS total
            FROM (
                SELECT dst AS ip, bytes AS down, 0 AS up FROM flow_stats WHERE bucket > now() - make_interval(hours => ?) AND dir = 'i' AND dst IS NOT NULL
                UNION ALL
                SELECT src, 0, bytes FROM flow_stats WHERE bucket > now() - make_interval(hours => ?) AND dir = 'i' AND src IS NOT NULL
            ) x
            WHERE x.ip << '10.0.0.0/8' OR x.ip << '172.16.0.0/12' OR x.ip << '192.168.0.0/16'
            GROUP BY x.ip ORDER BY sum(x.down + x.up) DESC LIMIT ?
        SQL, [$hours, $hours, $limit]));
    }

    /** Skrip RouterOS untuk paket-paket batas (hanya teks, dijalankan sendiri oleh engineer). */
    public static function script(Collection $policies, string $routerName): string
    {
        $q = fn ($s) => '"' . str_replace(['"', '\\', "\n", "\r"], '', $s) . '"';
        $lines = [
            '# Skrip queue dari ANTAREJA untuk ' . $routerName . ', dibuat ' . now()->format('Y-m-d H:i'),
            '# Periksa dulu, lalu tempel di Terminal Winbox atau SSH. ANTAREJA tidak mengirim skrip ini ke router.',
            '# Queue simple dibaca dari atas: queue khusus per IP harus di atas queue per subnet.',
            '# Bila menjalankan ulang, hapus dulu yang lama dengan perintah berikut (hapus tanda # di depannya):',
            '# /queue simple remove [find comment~"^ANTAREJA:"]',
            '# /queue type remove [find name~"^ant-"]',
            '',
        ];
        foreach ($policies as $p) {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($p->name)), '-') ?: 'paket' . $p->id;
            $slug = substr($slug, 0, 40);
            $target = implode(',', preg_split('/\s*,\s*/', trim($p->target)));
            $lines[] = '# Paket ' . str_replace(["\n", "\r"], ' ', $p->name) . ($p->note ? ': ' . str_replace(["\n", "\r"], ' ', $p->note) : '');
            if ($p->mode === 'pcq') {
                $lines[] = '/queue type';
                $lines[] = "add name=ant-{$slug}-down kind=pcq pcq-classifier=dst-address pcq-rate=" . self::rate((int) $p->user_down);
                $lines[] = "add name=ant-{$slug}-up kind=pcq pcq-classifier=src-address pcq-rate=" . self::rate((int) $p->user_up);
                $lines[] = '/queue simple';
                $lines[] = 'add name=' . $q('ANT ' . $p->name) . " target={$target} queue=ant-{$slug}-up/ant-{$slug}-down max-limit="
                    . self::rate((int) $p->total_up) . '/' . self::rate((int) $p->total_down) . ' comment=' . $q('ANTAREJA: ' . $p->name);
            } else {
                $lines[] = '/queue simple';
                $lines[] = 'add name=' . $q('ANT ' . $p->name) . " target={$target} max-limit="
                    . self::rate((int) $p->total_up) . '/' . self::rate((int) $p->total_down) . ' comment=' . $q('ANTAREJA: ' . $p->name);
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    /**
     * Saran: [tone, judul, isi, ?[label, url]].
     *
     * @param  Collection  $subnets  subnet non-container (id, cidr, name, role)
     * @param  Collection  $queues  queue aktif dari router (target, max_up, max_down, queue_kind, disabled)
     * @param  Collection  $policies  paket batas ANTAREJA
     * @param  Collection  $usage  hasil usage()
     * @param  array  $isps  [name, mbps, peak_bps]
     */
    public static function advice(Collection $subnets, Collection $queues, Collection $policies, Collection $usage, array $isps, int $routers, bool $canEdit): array
    {
        $out = [];
        // Simple queue dibaca dari atas: queue pertama yang cocok yang menentukan, jadi queue bypass tanpa batas di atas
        // membuat target di bawahnya tetap tidak terbatas. Paket ANTAREJA dihitung sebagai rencana batas dan didahulukan.
        $order = [];
        foreach ($policies as $p) { // skrip paket dianjurkan dipasang di atas queue lain
            $order[] = [self::ranges($p->target), true];
        }
        foreach ($queues->where('disabled', false) as $qq) {
            $order[] = [self::ranges($qq->target), $qq->max_down || $qq->max_up || str_contains((string) $qq->queue_kind, 'pcq')];
        }
        $isLimited = function (string $target) use ($order): bool {
            foreach ($order as [$r, $on]) {
                if (self::covers($r, $target)) {
                    return $on;
                }
            }

            return false;
        };

        foreach ($isps as $i) {
            if (! $i['mbps']) {
                $out[] = ['info', "Kapasitas {$i['name']} belum diisi", 'Isi bandwidth langganan di Laporan SLA link ISP supaya ANTAREJA bisa menghitung seberapa penuh link ini.', null];
            } elseif ($i['peak'] !== null && $i['peak'] >= 0.9 * $i['mbps'] * 1e6) {
                $pct = round($i['peak'] / ($i['mbps'] * 1e6) * 100);
                $out[] = ['crit', "{$i['name']} penuh, puncak {$pct}% dalam 24 jam", 'Saat link penuh, antrean terjadi di modem ISP dan latensi melonjak, jadi semua terasa lemot. Batasi total trafik di router sedikit di bawah kapasitas (sekitar 90%), lalu bagi rata per pengguna dengan PCQ. Lihat juga pemakai terbesar di bawah.', null];
            }
        }

        foreach ($subnets as $s) {
            $label = trim(($s->name ?? '') . ' ' . ($s->role ?? ''));
            if (preg_match(self::WIFI, $label) && ! $isLimited($s->cidr)) {
                $tamu = preg_match('/tamu|guest|hotspot/i', $label);
                $out[] = ['warn', "WiFi {$s->cidr}" . ($s->name ? " ({$s->name})" : '') . ' belum dibatasi',
                    'Tanpa batas, satu pengguna yang mengunduh besar bisa menghabiskan bandwidth semua orang. Saran: PCQ bagi rata per pengguna, maksimal ' . ($tamu ? '2 Mbps turun dan 1 Mbps naik untuk tamu.' : '5 Mbps turun dan 2 Mbps naik per karyawan.'),
                    $canEdit ? ['Buat paket', route('bandwidth.index', ['preset' => $tamu ? 'tamu' : 'karyawan', 'subnet' => $s->id]) . '#paket'] : null];
            }
            if (preg_match('/cctv|kamera|nvr/i', $label)) {
                foreach ($policies as $p) {
                    if ($p->mode === 'pcq' && $p->user_down && $p->user_down < 4000 && self::covers(self::ranges($p->target), $s->cidr)) {
                        $out[] = ['warn', "Paket {$p->name} memotong CCTV {$s->cidr}", 'Batas per IP yang kecil membuat gambar kamera patah. Atur bitrate di kamera atau NVR, dan jangan lewatkan trafik CCTV ke ISP.', null];
                    }
                }
            }
        }

        $sum = (float) $usage->sum('total');
        foreach ($usage->take(5) as $u) {
            if ($sum > 0 && $u->total >= 0.25 * $sum && $u->total >= 2e9 && ! $isLimited($u->ip)) {
                $out[] = ['warn', "{$u->ip} memakai " . round($u->total / $sum * 100) . '% trafik 24 jam', 'Total ' . self::bytes($u->total) . '. Cek apa yang dijalankan (update, backup ke cloud, unduhan, streaming). Bila wajar, beri batas per IP. Bila tidak, tindak lanjuti penggunanya.',
                    $canEdit ? ['Batasi IP ini', route('bandwidth.index', ['target' => $u->ip]) . '#paket'] : null];
            }
        }

        $off = $queues->where('disabled', true)->count();
        if ($off) {
            $out[] = ['info', "{$off} queue di router dalam keadaan nonaktif", 'Queue nonaktif tidak membatasi apa pun. Hapus bila tidak dipakai supaya daftar queue tetap rapi.', null];
        }
        if ($routers === 0) {
            $out[] = ['info', 'Queue di router belum terbaca', 'Buka Perangkat, pilih router MikroTik, klik Ubah. Isi User dan Password SSH di bagian Backup konfigurasi, lalu di Mapping IP otomatis pilih MikroTik (lewat SSH) dan simpan. Cukup user grup read. Queue dibaca tiap 15 menit, hanya baca.', null];
        }
        if ($usage->isEmpty()) {
            $host = parse_url(url('/'), PHP_URL_HOST) ?: 'IP server ANTAREJA';
            $out[] = ['info', 'Belum ada data pemakaian per IP', "Pemakaian per IP dibaca dari NetFlow. Di MikroTik jalankan: /ip traffic-flow set enabled=yes interfaces=all lalu /ip traffic-flow target add dst-address={$host} port=2055 version=9. Router juga harus terdaftar di ANTAREJA.", null];
        }

        return $out;
    }
}
