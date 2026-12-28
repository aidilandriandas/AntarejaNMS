<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Daftar IP: catatan IP (Excel / manual) digabung dengan yang benar-benar terlihat di jaringan
 * (perangkat yang dipantau, tabel ARP router 7 hari, IP interface perangkat), supaya beda catatan dan kenyataan
 * kelihatan: tercatat tapi tidak terlihat, terlihat tapi belum tercatat, atau MAC-nya beda.
 */
class IpamList
{
    public const STATES = [
        'ok' => 'Tercatat, aktif',
        'mac' => 'MAC beda',
        'quiet' => 'Tercatat, tidak terlihat',
        'new' => 'Belum tercatat',
    ];

    /** @return Collection<int, array> urut IP */
    public function rows(array $f = []): Collection
    {
        $all = ($f['scope'] ?? '') === 'semua';
        $subnets = collect(DB::select('SELECT id, cidr::text AS cidr, name, vlan, vlan_name, host(network(cidr)) AS net, masklen(cidr) AS bits FROM subnets WHERE family(cidr) = 4'))
            ->map(function ($s) {
                $s->lo = ip2long($s->net);
                $s->hi = $s->lo + 2 ** (32 - (int) $s->bits) - 1;

                return $s;
            })->sortByDesc('bits')->values();
        $ranges = DB::table('ip_ranges')->get(['subnet_id', 'start_ip', 'end_ip', 'purpose'])
            ->map(fn ($r) => (object) ['subnet_id' => $r->subnet_id, 'lo' => ip2long($r->start_ip), 'hi' => ip2long($r->end_ip), 'purpose' => $r->purpose]);

        $ips = [];
        $slot = function (string $ip) use (&$ips) {
            return $ips[$ip] ??= ['ip' => $ip, 'record' => null, 'device' => null, 'arp_mac' => null, 'arp_seen' => null, 'iface' => null];
        };
        foreach (DB::table('ip_records')->get() as $r) {
            $r->ip = (string) $r->ip;
            $slot($r->ip);
            $ips[$r->ip]['record'] = $r;
        }
        foreach (DB::select("SELECT id, name, host, status, category, last_ping_at FROM devices WHERE host ~ '^\\d{1,3}(\\.\\d{1,3}){3}$'") as $d) {
            $slot($d->host);
            $ips[$d->host]['device'] ??= $d;
        }
        foreach (DB::select("SELECT DISTINCT ON (ip) host(ip) AS ip, mac, last_seen FROM arp_entries WHERE family(ip) = 4 AND last_seen > now() - interval '7 days' ORDER BY ip, last_seen DESC") as $a) {
            $slot($a->ip);
            $ips[$a->ip]['arp_mac'] = $a->mac;
            $ips[$a->ip]['arp_seen'] = $a->last_seen;
        }
        $presence = RouterPresence::map();
        foreach ($presence as $ip => $p) {
            if ($p->state !== 'off' || $p->dhcp) {
                $slot($ip);
            }
        }
        foreach (DB::select("SELECT DISTINCT ON (ip) host(ip) AS ip, lower(mac) AS mac, last_seen FROM ip_seen WHERE family(ip) = 4 AND mac IS NOT NULL AND (kind = 'arp' OR status = 'bound') ORDER BY ip, last_seen DESC") as $a) {
            if (isset($ips[$a->ip]) && (! $ips[$a->ip]['arp_seen'] || $a->last_seen > $ips[$a->ip]['arp_seen'])) {
                $ips[$a->ip]['arp_mac'] ??= $a->mac;
                $ips[$a->ip]['arp_seen'] = $a->last_seen;
            }
        }
        foreach (DB::select('SELECT DISTINCT ON (di.ip) host(di.ip) AS ip, d.id, d.name FROM device_ips di JOIN devices d ON d.id = di.device_id WHERE family(di.ip) = 4 ORDER BY di.ip, d.id') as $i) {
            if (isset($ips[$i->ip]) || $all) {
                $slot($i->ip);
                $ips[$i->ip]['iface'] = $i;
            }
        }

        $out = [];
        foreach ($ips as $ip => $e) {
            $n = ip2long($ip);
            $sub = $subnets->first(fn ($s) => $n >= $s->lo && $n <= $s->hi);
            if (! $all && ! $sub && ! $e['record'] && ! $e['device']) {
                continue; // ARP dari jaringan yang tidak dicatat: tampil di "Semua"
            }
            $range = $sub ? $ranges->first(fn ($r) => $r->subnet_id === $sub->id && $n >= $r->lo && $n <= $r->hi) : null;
            $rec = $e['record'];
            $dev = $e['device'];
            $pr = $presence[$ip] ?? null;
            $seen = $e['arp_seen'] !== null || ($dev && $dev->status === 'up') || ($pr && $pr->state !== 'off');
            $state = ! $rec ? 'new' : (! $seen ? 'quiet' : ($rec->mac && $e['arp_mac'] && strtolower($rec->mac) !== strtolower($e['arp_mac']) ? 'mac' : 'ok'));
            $out[] = [
                'ip' => $ip, 'n' => $n, 'state' => $state,
                'name' => $rec?->name ?? $dev?->name ?? $e['iface']?->name,
                'kind' => $rec?->kind, 'record' => $rec, 'device' => $dev, 'iface' => $e['iface'],
                'mac' => $rec?->mac, 'arp_mac' => $e['arp_mac'], 'seen' => $e['arp_seen'] ?? ($dev && $dev->status === 'up' ? $dev->last_ping_at : null),
                'subnet' => $sub, 'purpose' => $range?->purpose,
                'presence' => $pr,
            ];
        }
        $rows = collect($out)->sortBy('n')->values();

        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        if ($q !== '') {
            $qm = preg_replace('/[^0-9a-f]/', '', $q);
            $rows = $rows->filter(fn ($r) => str_starts_with($r['ip'], $q)
                || str_contains(mb_strtolower((string) $r['name']), $q)
                || str_contains(mb_strtolower((string) ($r['record']?->location)), $q)
                || str_contains(mb_strtolower((string) ($r['record']?->model)), $q)
                || ($qm !== '' && strlen($qm) >= 4 && (str_contains(str_replace(':', '', (string) $r['mac']), $qm) || str_contains(str_replace(':', '', (string) $r['arp_mac']), $qm))));
        }
        if (! empty($f['state']) && isset(self::STATES[$f['state']])) {
            $rows = $rows->where('state', $f['state']);
        }
        if (! empty($f['router'])) {
            $rows = $rows->filter(fn ($r) => match ($f['router']) {
                'online' => $r['presence']?->state === 'online',
                'waiting' => $r['presence']?->state === 'waiting',
                'nodhcp' => (bool) $r['presence']?->nodhcp,
                'off' => ! $r['presence'] || $r['presence']->state === 'off',
                default => true,
            });
        }
        if (! empty($f['kind'])) {
            $rows = $rows->where('kind', $f['kind']);
        }
        if (! empty($f['subnet'])) {
            $rows = $rows->filter(fn ($r) => $r['subnet'] && (int) $r['subnet']->id === (int) $f['subnet']);
        }

        return $rows->values();
    }
}
