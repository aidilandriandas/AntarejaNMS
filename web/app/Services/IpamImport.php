<?php

namespace App\Services;

use App\Support\Xlsx;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Impor mapping IP dari Excel engineer:
 * - sheet berisi kolom "Network" (mis. "Mapping VLAN") jadi subnet + gateway + VLAN + range peruntukan;
 * - sheet perangkat (Switch, AP, PTMP & PTP, Router, Server, NVR, Kamera, IP Publik, ...) jadi catatan IP.
 * Kolom dikenali dari judulnya, bukan posisinya. Kolom berjudul user, password, atau SSID tidak pernah dibaca.
 * Sheet turunan (Dashboard, Daftar IP, Peta IP, Data) dilewati karena isinya hasil rumus dari sheet lain.
 */
class IpamImport
{
    public const KINDS = [
        'switch' => 'Switch', 'ap' => 'AP', 'ptp' => 'PTP / PTMP', 'router' => 'Router', 'server' => 'Server', 'vm' => 'VM',
        'nvr' => 'NVR', 'kamera' => 'Kamera', 'publik' => 'IP publik', 'printer' => 'Printer', 'lain' => 'Lainnya',
    ];

    private const SKIP_SHEETS = ['dashboard', 'daftar ip', 'peta ip', 'data', 'aturan ip'];

    private const SECRET = '/user|pass|sandi|ssid|kunci|secret|token/i';

    /** Baca berkas menjadi data impor (tanpa menyentuh database). */
    public function parse(string $path): array
    {
        $x = new Xlsx($path);
        $out = ['subnets' => [], 'records' => [], 'skipped' => [], 'warnings' => [], 'sheets' => []];
        foreach ($x->sheetNames() as $sheet) {
            if (in_array(mb_strtolower(trim($sheet)), self::SKIP_SHEETS, true)) {
                continue;
            }
            $rows = $x->rows($sheet);
            if ($this->findHeader($rows, fn ($h) => in_array('network', $h, true)) !== null) {
                $this->parseMapping($sheet, $rows, $out);
            } else {
                $this->parseDevices($sheet, $rows, $out);
            }
        }
        if (! $out['subnets'] && ! $out['records']) {
            throw new RuntimeException('Tidak ada data IP yang dikenali. Pastikan ada sheet dengan kolom "Network" (mapping VLAN) atau sheet perangkat dengan kolom "Nama ..." dan "IP ...".');
        }
        $out['records'] = array_values($out['records']);
        $out['subnets'] = array_values($out['subnets']);

        return $out;
    }

    /** Ringkasan perubahan bila data diterapkan. */
    public function plan(array $data, bool $sync): array
    {
        $existing = DB::table('subnets')->get()->keyBy(fn ($s) => (string) $s->cidr);
        $subNew = $subUpd = $subSame = 0;
        foreach ($data['subnets'] as $s) {
            $e = $existing[$s['cidr']] ?? null;
            if (! $e) {
                $subNew++;
            } elseif ($this->subnetChanged($e, $s)) {
                $subUpd++;
            } else {
                $subSame++;
            }
        }
        $recs = DB::table('ip_records')->get()->keyBy(fn ($r) => (string) $r->ip);
        $recNew = $recUpd = $recSame = 0;
        $inFile = [];
        foreach ($data['records'] as $r) {
            $inFile[$r['ip']] = true;
            $e = $recs[$r['ip']] ?? null;
            if (! $e) {
                $recNew++;
            } elseif ($this->recordChanged($e, $r)) {
                $recUpd++;
            } else {
                $recSame++;
            }
        }
        $gone = $sync ? $recs->filter(fn ($r) => $r->source === 'excel' && ! isset($inFile[(string) $r->ip]))->count() : 0;

        // IP di luar semua subnet (dari berkas maupun yang sudah ada)
        $nets = array_merge(array_column($data['subnets'], 'cidr'), $existing->keys()->all());
        $outside = [];
        foreach ($data['records'] as $r) {
            if ($r['kind'] !== 'publik' && ! self::inAny($r['ip'], $nets)) {
                $outside[self::prefix24($r['ip'])] = ($outside[self::prefix24($r['ip'])] ?? 0) + 1;
            }
        }

        return [
            'subnets' => ['new' => $subNew, 'update' => $subUpd, 'same' => $subSame],
            'ranges' => array_sum(array_map(fn ($s) => count($s['ranges']), $data['subnets'])),
            'records' => ['new' => $recNew, 'update' => $recUpd, 'same' => $recSame, 'delete' => $gone],
            'kinds' => array_count_values(array_column($data['records'], 'kind')),
            'sheets' => $data['sheets'],
            'skipped' => $data['skipped'],
            'warnings' => $data['warnings'],
            'outside' => $outside,
        ];
    }

    /** Terapkan ke database. Kembalian: ringkasan jumlah. */
    public function apply(array $data, bool $sync): array
    {
        return DB::transaction(function () use ($data, $sync) {
            $n = ['subnets' => 0, 'ranges' => 0, 'records' => 0, 'deleted' => 0];
            foreach ($data['subnets'] as $s) {
                $vals = ['gateway' => $s['gateway'], 'vlan' => $s['vlan'], 'vlan_name' => $s['vlan_name'], 'iface' => $s['iface'], 'updated_at' => now()];
                foreach (['name', 'note'] as $k) {
                    if ($s[$k] !== null) {
                        $vals[$k] = $s[$k];
                    }
                }
                $id = DB::table('subnets')->where('cidr', $s['cidr'])->value('id');
                if ($id) {
                    DB::table('subnets')->where('id', $id)->update($vals);
                } else {
                    $id = DB::table('subnets')->insertGetId($vals + ['cidr' => $s['cidr'], 'name' => $s['name'], 'note' => $s['note'], 'source' => 'manual', 'created_at' => now()]);
                }
                $n['subnets']++;
                DB::table('ip_ranges')->where('subnet_id', $id)->delete();
                foreach ($s['ranges'] as $r) {
                    DB::table('ip_ranges')->insert(['subnet_id' => $id, 'start_ip' => $r['start'], 'end_ip' => $r['end'], 'purpose' => $r['purpose'], 'note' => $r['note']]);
                    $n['ranges']++;
                }
            }
            $keep = [];
            foreach ($data['records'] as $r) {
                $keep[] = $r['ip'];
                DB::table('ip_records')->upsert([[
                    'ip' => $r['ip'], 'name' => $r['name'], 'kind' => $r['kind'], 'mac' => $r['mac'], 'model' => $r['model'],
                    'location' => $r['location'], 'note' => $r['note'], 'source' => 'excel', 'created_at' => now(), 'updated_at' => now(),
                ]], ['ip'], ['name', 'kind', 'mac', 'model', 'location', 'note', 'source', 'updated_at']);
                $n['records']++;
            }
            if ($sync) {
                $q = DB::table('ip_records')->where('source', 'excel');
                if ($keep) {
                    $q->whereRaw('NOT (host(ip) = ANY(?::text[]))', ['{' . implode(',', $keep) . '}']);
                }
                $n['deleted'] = $q->delete();
                // IP perangkat yang catatan Excel-nya baru dihapus tetap tercatat (dari daftar perangkat)
                DB::statement(<<<'SQL'
                    INSERT INTO ip_records (ip, name, kind, source, note, created_at, updated_at)
                    SELECT DISTINCT ON (host::inet) host::inet, left(name, 128), antareja_ipam_kind(category), 'device', 'Dicatat otomatis dari daftar perangkat', now(), now()
                    FROM devices WHERE host ~ '^(25[0-5]|2[0-4]\d|1?\d?\d)(\.(25[0-5]|2[0-4]\d|1?\d?\d)){3}$'
                    ORDER BY host::inet, id
                    ON CONFLICT (ip) DO NOTHING
                    SQL);
            }

            return $n;
        });
    }

    // ---------------------------------------------------------------- mapping VLAN

    private function parseMapping(string $sheet, array $rows, array &$out): void
    {
        [$hRow, $cols] = $this->findHeader($rows, fn ($h) => in_array('network', $h, true));
        $c = fn (string ...$names) => $this->col($cols, $names);
        $iNo = $c('no');
        $iIf = $c('interface');
        $iVlan = $c('vlan id');
        $iVname = $c('nama vlan');
        $iNet = $c('network');
        $iGw = $c('gateway');
        $iRange = $c('range ip', 'range');
        $iPurp = $c('peruntukan');
        $iFrom = $c('ip awal');
        $iTo = $c('ip akhir');
        $iNote = $c('keterangan');
        $group = ['vlan' => null, 'vlan_name' => null, 'iface' => null];
        $cur = null;
        $count = 0;
        foreach ($rows as $no => $row) {
            if ($no <= $hRow) {
                continue;
            }
            $get = fn (?int $i) => $i === null ? null : self::clean($row[$i] ?? null);
            $net = $get($iNet);
            $newGroup = $get($iNo) !== null;
            if ($newGroup) {
                $vlan = $get($iVlan);
                $group = [
                    'vlan' => is_numeric($vlan) && (int) $vlan >= 1 && (int) $vlan <= 4094 ? (int) $vlan : null,
                    'vlan_name' => self::cut($get($iVname), 64),
                    'iface' => self::cut($get($iIf), 32),
                ];
            }
            if ($net !== null) {
                $cidr = self::cidr((string) $net);
                if ($cidr === null) {
                    $this->skip($out, $sheet, $no, "network \"{$net}\" bukan CIDR IPv4");
                    $cur = null;

                    continue;
                }
                $gw = $get($iGw);
                $gw = $gw !== null && self::ip((string) $gw) && self::inCidr((string) $gw, $cidr) ? (string) $gw : null;
                if (isset($out['subnets'][$cidr])) {
                    $out['warnings'][] = "{$sheet} baris {$no}: subnet {$cidr} ditulis lebih dari sekali, range-nya digabung.";
                } else {
                    $out['subnets'][$cidr] = $group + ['cidr' => $cidr, 'gateway' => $gw, 'name' => null, 'note' => self::cut($get($iNote), 1000), 'ranges' => []];
                    $count++;
                }
                $cur = $cidr;
            }
            if ($cur === null) {
                continue;
            }
            // range peruntukan: kolom "Range IP" (a - b) atau IP Awal / IP Akhir
            $purpose = self::cut($get($iPurp), 64);
            $from = $get($iFrom);
            $to = $get($iTo);
            $rng = $get($iRange);
            if ($rng !== null && preg_match('/^\s*(\d{1,3}(?:\.\d{1,3}){3})\s*(?:-|–|s\/?d|sampai)\s*(\d{1,3}(?:\.\d{1,3}){3})\s*$/iu', (string) $rng, $m)) {
                [$from, $to] = [$m[1], $m[2]];
            }
            if ($purpose === null || $from === null || $to === null) {
                continue;
            }
            if (! self::ip((string) $from) || ! self::ip((string) $to) || ip2long((string) $from) > ip2long((string) $to)
                || ! self::inCidr((string) $from, $cur) || ! self::inCidr((string) $to, $cur)) {
                $this->skip($out, $sheet, $no, "range {$from} sampai {$to} tidak di dalam {$cur}");

                continue;
            }
            $out['subnets'][$cur]['ranges'][] = ['start' => (string) $from, 'end' => (string) $to, 'purpose' => $purpose,
                'note' => $newGroup || $net !== null ? null : self::cut($get($iNote), 255)];
        }
        // nama subnet: peruntukan bila hanya satu, selain itu nama VLAN
        foreach ($out['subnets'] as &$s) {
            $p = array_values(array_unique(array_column($s['ranges'], 'purpose')));
            $s['name'] = self::cut(count($p) === 1 ? $p[0] : ($s['vlan_name'] ?? null), 128);
        }
        unset($s);
        $out['sheets'][$sheet] = "{$count} subnet";
    }

    // ---------------------------------------------------------------- sheet perangkat

    private function parseDevices(string $sheet, array $rows, array &$out): void
    {
        $isHeader = fn (array $h) => $this->ipCol($h) !== null && ($this->nameCol($h) !== null || in_array('ip publik', $h, true));
        $map = null;
        $count = 0;
        foreach ($rows as $no => $row) {
            $h = array_map(fn ($v) => is_string($v) ? mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v))) : '', $row);
            if ($isHeader($h)) {
                $map = $this->deviceMap($sheet, $h);

                continue;
            }
            if ($map === null) {
                continue;
            }
            $get = fn (?int $i) => $i === null ? null : self::clean($row[$i] ?? null);
            $ip = $get($map['ip']);
            if ($ip === null || $ip === 0) {
                continue;
            }
            $ip = trim((string) $ip);
            if (! self::ip($ip)) {
                if (preg_match('/\d/', $ip)) {
                    $this->skip($out, $sheet, $no, "\"{$ip}\" bukan alamat IPv4");
                }

                continue;
            }
            $name = self::cut($get($map['name']), 128);
            $mac = self::mac($get($map['mac']));
            if ($get($map['mac']) !== null && $mac === null) {
                $out['warnings'][] = "{$sheet} baris {$no}: MAC \"{$get($map['mac'])}\" tidak dikenali, dikosongkan.";
            }
            $kind = $map['kind'];
            if ($kind === 'ptp' && $map['type'] !== null && preg_match('/ptmp|ptp/i', (string) $get($map['type']))) {
                $kind = 'ptp';
            }
            if ($name === null && $mac === null && $kind !== 'publik') {
                $this->skip($out, $sheet, $no, 'nama dan MAC kosong');

                continue;
            }
            if (isset($out['records'][$ip])) {
                $out['warnings'][] = "{$sheet} baris {$no}: IP {$ip} sudah tercatat di {$out['records'][$ip]['from']}, baris ini dilewati.";

                continue;
            }
            $loc = $get($map['loc']) ?? $get($map['loc2']);
            $note = $get($map['note']);
            $out['records'][$ip] = [
                'ip' => $ip, 'name' => $name, 'kind' => $kind, 'mac' => $mac, 'model' => self::cut($get($map['model']), 64),
                'location' => self::cut($loc, 128), 'note' => self::cut($note, 255), 'from' => "{$sheet} baris {$no}",
            ];
            $count++;
        }
        if ($count) {
            $out['sheets'][$sheet] = "{$count} IP";
        }
    }

    private function deviceMap(string $sheet, array $h): array
    {
        $name = $this->nameCol($h);
        $nameHdr = $name !== null ? $h[$name] : '';
        $s = mb_strtolower($sheet);
        $kind = match (true) {
            str_contains($nameHdr, 'vm') => 'vm',
            str_contains($nameHdr, 'server') => 'server',
            str_contains($nameHdr, 'switch') || str_contains($s, 'switch') => 'switch',
            str_contains($nameHdr, 'nvr') => 'nvr',
            str_contains($nameHdr, 'kamera') || str_contains($s, 'kamera') || str_contains($s, 'cctv') => 'kamera',
            str_contains($nameHdr, 'router') || str_contains($s, 'router') => 'router',
            str_contains($s, 'ptp') || str_contains($s, 'ptmp') || str_contains($s, 'radio') => 'ptp',
            in_array('ip publik', $h, true) || str_contains($s, 'publik') => 'publik',
            str_contains($nameHdr, ' ap') || $s === 'ap' || str_contains($s, 'access point') => 'ap',
            str_contains($s, 'printer') => 'printer',
            default => 'lain',
        };
        $find = function (callable $ok) use ($h): ?int {
            foreach ($h as $i => $v) {
                if ($v !== '' && ! preg_match(self::SECRET, $v) && $ok($v)) {
                    return $i;
                }
            }

            return null;
        };

        return [
            'kind' => $kind,
            'ip' => $this->ipCol($h),
            'name' => $name,
            'mac' => $find(fn ($v) => str_contains($v, 'mac')),
            'model' => $find(fn ($v) => preg_match('/merk|merek|model|tipe perangkat/', $v) === 1),
            'loc' => $find(fn ($v) => str_contains($v, 'lokasi') || str_contains($v, 'titik')),
            'loc2' => $find(fn ($v) => preg_match('/^area/', $v) === 1),
            'note' => $find(fn ($v) => str_contains($v, 'keterangan') || str_contains($v, 'fungsi')),
            'type' => $find(fn ($v) => $v === 'tipe link'),
        ];
    }

    private function ipCol(array $h): ?int
    {
        foreach ($h as $i => $v) {
            if ($v !== '' && preg_match('/^(alamat )?ip\b/', $v) && ! preg_match('/angka|awal|akhir|range|tersedia|terpakai/', $v) && ! preg_match(self::SECRET, $v)) {
                return $i;
            }
        }

        return null;
    }

    private function nameCol(array $h): ?int
    {
        foreach ($h as $i => $v) {
            if ($v !== '' && str_starts_with($v, 'nama') && ! str_contains($v, 'vlan') && ! preg_match(self::SECRET, $v)) {
                return $i;
            }
        }

        return null;
    }

    // ---------------------------------------------------------------- bantuan

    /** @return array{0:int,1:array<int,string>}|null */
    private function findHeader(array $rows, callable $ok): ?array
    {
        foreach ($rows as $no => $row) {
            $h = array_map(fn ($v) => is_string($v) ? mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v))) : '', $row);
            if ($ok($h)) {
                return [$no, $h];
            }
            if ($no > 40) {
                break;
            }
        }

        return null;
    }

    private function col(array $cols, array $names): ?int
    {
        foreach ($names as $n) {
            $i = array_search($n, $cols, true);
            if ($i !== false && ! preg_match(self::SECRET, $n)) {
                return $i;
            }
        }

        return null;
    }

    private function skip(array &$out, string $sheet, int $row, string $why): void
    {
        $k = "{$sheet}: {$why}";
        $out['skipped'][$k] ??= ['sheet' => $sheet, 'why' => $why, 'rows' => []];
        if (count($out['skipped'][$k]['rows']) < 400) {
            $out['skipped'][$k]['rows'][] = $row;
        }
    }

    private function subnetChanged(object $e, array $s): bool
    {
        foreach (['gateway', 'vlan', 'vlan_name', 'iface'] as $k) {
            if ((string) ($e->$k ?? '') !== (string) ($s[$k] ?? '')) {
                return true;
            }
        }
        foreach (['name', 'note'] as $k) {
            if ($s[$k] !== null && (string) $e->$k !== (string) $s[$k]) {
                return true;
            }
        }
        $old = DB::table('ip_ranges')->where('subnet_id', $e->id)->orderBy('start_ip')->get(['start_ip', 'end_ip', 'purpose'])
            ->map(fn ($r) => "{$r->start_ip}-{$r->end_ip}-{$r->purpose}")->all();
        $new = collect($s['ranges'])->sortBy(fn ($r) => ip2long($r['start']))->map(fn ($r) => "{$r['start']}-{$r['end']}-{$r['purpose']}")->values()->all();

        return $old !== $new;
    }

    private function recordChanged(object $e, array $r): bool
    {
        foreach (['name', 'kind', 'mac', 'model', 'location', 'note'] as $k) {
            if ((string) ($e->$k ?? '') !== (string) ($r[$k] ?? '')) {
                return true;
            }
        }

        return $e->source !== 'excel';
    }

    public static function clean(mixed $v): mixed
    {
        if (is_string($v)) {
            $v = trim(preg_replace('/\s+/u', ' ', $v));

            return $v === '' || $v === '-' || $v === '–' ? null : $v;
        }

        return $v;
    }

    private static function cut(mixed $v, int $n): ?string
    {
        return $v === null ? null : mb_substr((string) $v, 0, $n);
    }

    public static function ip(string $v): bool
    {
        return filter_var($v, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    public static function cidr(string $v): ?string
    {
        if (! preg_match('/^\s*(\d{1,3}(?:\.\d{1,3}){3})\s*\/\s*(\d{1,2})\s*$/', $v, $m) || ! self::ip($m[1]) || (int) $m[2] < 8 || (int) $m[2] > 32) {
            return null;
        }
        $bits = (int) $m[2];

        return long2ip(ip2long($m[1]) & (-1 << (32 - $bits))) . '/' . $bits;
    }

    public static function inCidr(string $ip, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $mask = -1 << (32 - (int) $bits);

        return (ip2long($ip) & $mask) === (ip2long($net) & $mask);
    }

    private static function inAny(string $ip, array $nets): bool
    {
        foreach ($nets as $n) {
            if (self::inCidr($ip, (string) $n)) {
                return true;
            }
        }

        return false;
    }

    private static function prefix24(string $ip): string
    {
        return implode('.', array_slice(explode('.', $ip), 0, 3)) . '.0/24';
    }

    public static function mac(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $hex = strtolower(preg_replace('/[^0-9a-fA-F]/', '', (string) $v));

        return strlen($hex) === 12 ? implode(':', str_split($hex, 2)) : null;
    }
}
