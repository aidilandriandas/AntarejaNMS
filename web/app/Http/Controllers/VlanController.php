<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** VLAN di semua switch (Q-BRIDGE-MIB / Cisco VTP) dan kesehatan STP. Hanya baca, semua peran. */
class VlanController extends Controller
{
    public const STP = [1 => 'disabled', 2 => 'blocking', 3 => 'listening', 4 => 'learning', 5 => 'forwarding', 6 => 'broken'];

    /** Batas "STP tidak stabil", sama dengan problem engine collector (problems/stp.go): 3 perubahan dalam 1 jam. */
    public const FLAP_LIMIT = 3;

    /** Nomor VLAN dari nama interface: "vlan20", "Vlan20", "vlan-20-cctv", "Gi0/0.20", "ether2.30". Null bila tidak ada. */
    public static function idFromName(?string $name): ?int
    {
        $n = (string) $name;
        if (preg_match('/vlan[\s_-]?(\d{1,4})(?!\d)/i', $n, $m) || preg_match('/\.(\d{1,4})$/', $n, $m)) {
            $id = (int) $m[1];

            return $id >= 1 && $id <= 4094 ? $id : null;
        }

        return null;
    }

    /** "32768/00:11:22:33:44:55" menjadi [prioritas, mac]. */
    public static function bridgeId(?string $id): array
    {
        if (! $id || ! str_contains($id, '/')) {
            return [null, $id];
        }
        [$prio, $mac] = explode('/', $id, 2);

        return [(int) $prio, strtolower($mac)];
    }

    /** Interface VLAN di router/switch (tipe l2vlan 135, l3ipvlan 136, atau namanya berpola VLAN / subinterface). */
    public static function vlanInterfaces()
    {
        return DB::table('interfaces as i')->join('devices as d', 'd.id', '=', 'i.device_id')->where('d.enabled', true)
            ->where(fn ($q) => $q->whereIn('i.if_type', [135, 136])->orWhere('i.name', '~*', '^vlan[ _-]?[0-9]{1,4}')->orWhere('i.name', '~', '\.[0-9]{1,4}$'))
            ->orderBy('d.name')->orderBy('i.if_index')
            ->get(['i.device_id', 'i.if_index', 'i.name', 'i.alias', 'i.oper_up', 'i.admin_up', 'i.if_type', 'd.name as device'])
            ->map(function ($i) {
                $i->vlan_id = self::idFromName($i->name) ?? self::idFromName($i->alias);

                return $i;
            });
    }

    public function index(Request $request)
    {
        $rows = DB::table('device_vlans as v')->join('devices as d', 'd.id', '=', 'v.device_id')->where('d.enabled', true)
            ->orderBy('v.vlan_id')->orderBy('d.name')->get(['v.vlan_id', 'v.name', 'd.id as device_id', 'd.name as device']);
        $ifs = self::vlanInterfaces();
        $gw = $ifs->whereNotNull('vlan_id')->groupBy('vlan_id');

        // Port yang VLAN bawaannya (untagged / PVID) VLAN tertentu, per switch
        $ports = DB::table('interfaces as i')->join('devices as d', 'd.id', '=', 'i.device_id')->where('d.enabled', true)->whereNotNull('i.pvid')
            ->orderBy('d.name')->orderBy('i.if_index')->get(['i.device_id', 'i.if_index', 'i.name', 'i.oper_up', 'i.pvid', 'd.name as device'])
            ->groupBy('pvid');
        // Perangkat (MAC) yang terlihat di tiap VLAN 24 jam terakhir, dari tabel MAC switch
        $macs = DB::table('mac_locations')->whereNotNull('vlan')->where('last_seen', '>', now()->subDay())
            ->groupBy('vlan')->selectRaw('vlan, count(DISTINCT mac) AS n')->pluck('n', 'vlan');

        $ids = $rows->pluck('vlan_id')->merge($gw->keys())->unique()->sort()->values();
        $vlans = $ids->map(function ($id) use ($rows, $gw, $ports, $macs) {
            $list = $rows->where('vlan_id', $id)->values();
            $names = $list->pluck('name')->filter()->countBy()->sortDesc();
            $g = $gw[$id] ?? collect();
            $p = ($ports[$id] ?? collect())->groupBy('device');
            $name = $names->keys()->first() ?? $g->pluck('alias')->filter()->first();
            $issues = [];
            if ($names->count() > 1) {
                $issues[] = 'Nama beda antar switch';
            }
            if ($g->isNotEmpty() && $g->every(fn ($i) => ! $i->oper_up)) {
                $issues[] = 'Gateway down';
            }

            return ['id' => (int) $id, 'name' => $name, 'names' => $names, 'mismatch' => $names->count() > 1, 'devices' => $list,
                'gateways' => $g, 'ports' => $p, 'portCount' => $p->flatten(1)->count(), 'macs' => (int) ($macs[$id] ?? 0), 'issues' => $issues,
                'text' => mb_strtolower(trim("{$id} {$name} ".$names->keys()->implode(' ').' '.$list->pluck('device')->implode(' ').' '.$g->pluck('device')->implode(' ')))];
        });

        // ---------- Spanning tree ----------
        $stp = DB::table('devices as d')->leftJoin('interfaces as i', fn ($j) => $j->on('i.device_id', '=', 'd.id')->on('i.if_index', '=', 'd.stp_root_port'))
            ->where('d.enabled', true)->whereNotNull('d.stp_top_changes')->orderBy('d.name')
            ->get(['d.id', 'd.name', 'd.status', 'd.stp_root', 'd.stp_root_port', 'd.stp_top_changes', 'd.stp_last_change_at', 'i.name as root_if']);
        $changes = fn ($since) => DB::table('events')->where('kind', 'stp')->where('message', 'like', 'Topologi STP berubah%')
            ->where('at', '>', $since)->whereIn('device_id', $stp->pluck('id')->all() ?: [0])->groupBy('device_id')->selectRaw('device_id, count(*) AS n')->pluck('n', 'device_id');
        $hour = $changes(now()->subHour());
        $day = $changes(now()->subDay());
        $blocked = DB::table('interfaces')->whereIn('device_id', $stp->pluck('id')->all() ?: [0])->where('stp_state', 2)
            ->orderBy('if_index')->get(['device_id', 'if_index', 'name'])->groupBy('device_id');

        // Nama root bridge: switch yang melaporkan dirinya root, atau perangkat yang punya MAC root itu
        $rootMacs = $stp->map(fn ($s) => self::bridgeId($s->stp_root)[1])->filter()->unique()->values();
        $byMac = DB::table('interfaces as i')->join('devices as d', 'd.id', '=', 'i.device_id')->whereIn(DB::raw('lower(i.mac)'), $rootMacs->all() ?: [''])
            ->get(['d.id', 'd.name', DB::raw('lower(i.mac) as mac')])->keyBy('mac');
        $selfRoot = $stp->filter(fn ($s) => (int) $s->stp_root_port === 0 && $s->stp_root)->keyBy('stp_root');

        $domains = $stp->groupBy(fn ($s) => $s->stp_root ?: '')->map(function (Collection $list, $root) use ($selfRoot, $byMac, $hour, $day, $blocked) {
            [$prio, $mac] = self::bridgeId($root);
            $rd = $selfRoot[$root] ?? null;
            $rootDev = $rd ? ['id' => $rd->id, 'name' => $rd->name] : (isset($byMac[$mac]) ? ['id' => $byMac[$mac]->id, 'name' => $byMac[$mac]->name] : null);
            $switches = $list->map(function ($s) use ($hour, $day, $blocked) {
                $s->h = (int) ($hour[$s->id] ?? 0);
                $s->d = (int) ($day[$s->id] ?? 0);
                $s->state = $s->h >= self::FLAP_LIMIT ? 'unstable' : ($s->d > 0 ? 'changed' : 'stable');
                $s->blocked = $blocked[$s->id] ?? collect();
                $s->is_root = (int) $s->stp_root_port === 0;

                return $s;
            })->sortBy(fn ($s) => [$s->is_root ? 0 : 1, $s->name])->values();

            return ['root' => $root, 'prio' => $prio, 'mac' => $mac, 'rootDev' => $rootDev, 'switches' => $switches,
                'unstable' => $switches->where('state', 'unstable')->count()];
        })->sortBy(fn ($d) => [-$d['switches']->count()])->values();

        // ---------- Yang perlu dicek ----------
        $checks = [];
        foreach ($stp as $s) {
            $h = (int) ($hour[$s->id] ?? 0);
            if ($h >= self::FLAP_LIMIT) {
                $checks[] = ['tone' => 'crit', 'title' => "STP di {$s->name} berubah {$h} kali dalam 1 jam",
                    'body' => 'Jaringan di switch ini terus menyusun ulang jalurnya. Penyebab yang umum: ada port yang naik turun (kabel atau konektor longgar, radio putus sambung) atau ada loop kabel. Lihat kejadian port up/down di switch ini.',
                    'url' => route('devices.show', $s->id)];
            }
        }
        if ($domains->where('root', '!=', '')->count() > 1) {
            $checks[] = ['tone' => 'info', 'title' => "Ada {$domains->where('root', '!=', '')->count()} root bridge",
                'body' => 'Wajar bila switch-switch itu memang tidak tersambung satu sama lain (misalnya beda site atau dipisah router). Bila seharusnya satu jaringan, kemungkinan prioritas bridge belum diatur atau ada link yang terputus.'];
        }
        foreach ($vlans->where('mismatch', true) as $v) {
            $checks[] = ['tone' => 'warn', 'title' => "VLAN {$v['id']} punya nama berbeda: ".$v['names']->keys()->implode(', '),
                'body' => 'Nomor VLAN sama tetapi namanya tidak seragam. Tidak mengganggu trafik, tetapi bisa membingungkan saat troubleshooting. Samakan namanya di semua switch.'];
        }
        foreach ($vlans->filter(fn ($v) => in_array('Gateway down', $v['issues'], true)) as $v) {
            $checks[] = ['tone' => 'crit', 'title' => "Gateway VLAN {$v['id']}".($v['name'] ? " ({$v['name']})" : '').' down',
                'body' => 'Interface VLAN di router untuk VLAN ini sedang down, jadi perangkat di VLAN ini kemungkinan tidak bisa keluar ke jaringan lain.',
                'url' => route('ports.show', [$v['gateways']->first()->device_id, $v['gateways']->first()->if_index])];
        }

        // perangkat SNMP yang sudah terbaca interfacenya tetapi tanpa VLAN sama sekali: bantu menelusuri
        $withVlan = $rows->pluck('device_id')->merge($ifs->pluck('device_id'))->unique();
        $noVlan = DB::table('devices')->where('enabled', true)->where('snmp_enabled', true)->where('snmp_ok', true)
            ->whereIn('category', ['core', 'distribution', 'access', 'firewall'])->whereNotIn('id', $withVlan->all() ?: [0])->orderBy('name')->get(['id', 'name', 'category']);

        return view('vlans.index', [
            'vlans' => $vlans, 'domains' => $domains, 'checks' => $checks,
            'stats' => ['vlans' => $vlans->count(), 'switches' => $stp->count(), 'roots' => $domains->where('root', '!=', '')->count(),
                'blocked' => $blocked->flatten(1)->count(), 'unstable' => $domains->sum('unstable'), 'changed' => collect($day)->filter()->count()],
            'unnumbered' => $ifs->whereNull('vlan_id')->values(), 'noVlan' => $noVlan, 'q' => (string) $request->query('vlan', ''),
        ]);
    }
}
