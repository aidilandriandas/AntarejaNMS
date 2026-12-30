<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\IspLink;
use App\Models\Problem;
use App\Models\Setting;
use App\Services\Audit;
use App\Services\Metrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Global view: satu layar untuk TV NOC berisi problem terkini (berwarna per severity), ping WAN, uptime perangkat
 * penting, dan grafik bandwidth tiap link ISP, uplink pilihan, serta total semua link ISP.
 * Isi ubin dan grafik diatur di /pantau/atur (setting "globalview"); tanpa pengaturan, link ISP dipakai otomatis.
 */
class GlobalViewController extends Controller
{
    public const RANGES = ['1h' => 3600, '3h' => 3 * 3600, '6h' => 6 * 3600, '24h' => 86400];

    public const MAX_TILES = 24;

    public const MAX_PORTS = 16;

    /** @return array{ping: int[], uptime: int[], ports: array<int, array{d:int, i:int, label:string}>, isp: bool, ping_isp: bool} */
    public static function config(): array
    {
        $c = (array) Setting::get('globalview', []);

        return [
            'ping' => array_values(array_map('intval', (array) ($c['ping'] ?? []))),
            'uptime' => array_values(array_map('intval', (array) ($c['uptime'] ?? []))),
            'ports' => array_values(array_filter(array_map(fn ($p) => ['d' => (int) ($p['d'] ?? 0), 'i' => (int) ($p['i'] ?? 0), 'label' => (string) ($p['label'] ?? '')], (array) ($c['ports'] ?? [])), fn ($p) => $p['d'] > 0)),
            'isp' => (bool) ($c['isp'] ?? true),
            // daftar ping kosong: pakai ping WAN link ISP (bawaan) atau sembunyikan panel ping
            'ping_isp' => (bool) ($c['ping_isp'] ?? true),
        ];
    }

    /** Perangkat ping tiap link ISP (atau routernya bila tidak ada), urut nama link. */
    public static function ispPingIds(): array
    {
        return IspLink::orderBy('name')->get(['ping_device_id', 'device_id'])->map(fn ($l) => (int) ($l->ping_device_id ?: $l->device_id))->filter()->unique()->values()->all();
    }

    public function index()
    {
        return view('globalview.index', ['ranges' => array_keys(self::RANGES)]);
    }

    /** Problem, ping, dan uptime. Dipanggil tiap 15 detik. */
    public function data(): JsonResponse
    {
        $c = self::config();
        $problems = Problem::open()->with('device:id,name,host')->triage()->limit(60)->get()->map(fn (Problem $p) => [
            'id' => $p->id,
            'at' => $p->started_at->format('d/m/Y H:i:s'),
            'start' => $p->started_at->timestamp,
            'host' => $p->device?->name ?? '?',
            'dev' => $p->device_id,
            'title' => $p->title,
            'sev' => $p->severity,
            'sup' => $p->suppressed ? ($p->suppressed_note ?: 'ditekan') : null,
            'ack' => $p->acked_at !== null,
        ]);

        $pingIds = $c['ping'] ?: ($c['isp'] && $c['ping_isp'] ? self::ispPingIds() : []);
        $devs = Device::whereIn('id', array_merge($pingIds, $c['uptime']) ?: [0])
            ->get(['id', 'name', 'host', 'status', 'last_rtt_ms', 'last_loss_pct', 'uptime_seconds', 'last_snmp_at'])->keyBy('id');
        $state = fn ($d) => $d->status === 'down' ? 'down' : ($d->status === 'unknown' ? 'unknown' : 'up');

        $ping = collect($pingIds)->map(fn ($id) => $devs[$id] ?? null)->filter()->map(fn ($d) => [
            'id' => $d->id, 'name' => $d->name, 'host' => $d->host, 'state' => $state($d),
            'rtt' => $d->last_rtt_ms !== null ? round((float) $d->last_rtt_ms, 2) : null,
            'loss' => $d->last_loss_pct !== null ? round((float) $d->last_loss_pct, 1) : null,
        ])->values();

        $uptime = collect($c['uptime'])->map(fn ($id) => $devs[$id] ?? null)->filter()->map(fn ($d) => [
            'id' => $d->id, 'name' => $d->name, 'state' => $state($d),
            // uptime saat terakhir dibaca SNMP, ditambah waktu sejak itu (bila perangkat masih up)
            'base' => $d->uptime_seconds !== null && $d->status === 'up'
                ? (int) $d->uptime_seconds + ($d->last_snmp_at ? max(0, (int) $d->last_snmp_at->diffInSeconds(now(), true)) : 0) : null,
        ])->values();

        return response()->json(['problems' => $problems, 'ping' => $ping, 'uptime' => $uptime, 'now' => time()])
            ->header('Cache-Control', 'no-store');
    }

    /** Panel grafik: [label, device_id, if_index, ping_device_id|null, isp?] */
    private function panels(array $c): array
    {
        $out = [];
        if ($c['isp']) {
            foreach (IspLink::whereNotNull('if_index')->orderBy('name')->get() as $l) {
                $out[] = ['key' => 'isp' . $l->id, 'title' => 'ISP ' . $l->name, 'd' => (int) $l->device_id, 'i' => (int) $l->if_index,
                    'ping' => $l->ping_device_id ? (int) $l->ping_device_id : null, 'isp' => true, 'cap' => $l->bandwidth_mbps ? $l->bandwidth_mbps * 1e6 : null];
            }
        }
        foreach ($c['ports'] as $n => $p) {
            $out[] = ['key' => 'p' . $n, 'title' => $p['label'], 'd' => $p['d'], 'i' => $p['i'], 'ping' => null, 'isp' => false, 'cap' => null];
        }
        // hanya perangkat yang boleh dilihat akun ini
        $ok = Device::whereIn('id', array_column($out, 'd') ?: [0])->pluck('id')->flip();

        return array_values(array_filter($out, fn ($p) => isset($ok[$p['d']])));
    }

    public function graphs(Request $request, Metrics $metrics): JsonResponse
    {
        $seconds = self::RANGES[$request->query('range', '3h')] ?? self::RANGES['3h'];
        $panels = $this->panels(self::config());
        $end = time();
        $start = $end - $seconds;
        $step = max(60, intdiv($seconds, 240));
        $times = range($start - $start % $step + $step, $end - $end % $step, $step);
        $index = array_flip($times);
        $empty = array_fill(0, count($times), null);
        $res = ['t' => $times, 'panels' => [], 'total' => null];
        if (! $panels) {
            return response()->json($res);
        }

        $names = DB::table('interfaces')->where(function ($q) use ($panels) {
            foreach ($panels as $p) {
                $q->orWhere(fn ($w) => $w->where('device_id', $p['d'])->where('if_index', $p['i']));
            }
        })->get(['device_id', 'if_index', 'name', 'alias', 'speed_bps'])->keyBy(fn ($r) => $r->device_id . ':' . $r->if_index);
        $devNames = Device::whereIn('id', array_column($panels, 'd'))->pluck('name', 'id');

        $win = max(2 * $step, 300) . 's';
        $want = [];
        foreach ($panels as $p) {
            $want[$p['d'] . ':' . $p['i']] = true;
        }
        $sel = 'device_id=~"' . implode('|', array_unique(array_column($panels, 'd'))) . '"';
        $series = [];
        foreach (['in' => 'antareja_if_in_octets_total', 'out' => 'antareja_if_out_octets_total'] as $dir => $metric) {
            foreach ($metrics->matrix("rate({$metric}{{$sel}}[{$win}]) * 8", $start, $end, $step) as [$labels, $vals]) {
                $k = (int) ($labels['device_id'] ?? 0) . ':' . (int) ($labels['if_index'] ?? -1);
                if (! isset($want[$k])) {
                    continue;
                }
                $series[$k][$dir] ??= $empty;
                foreach ($vals as $ts => $v) {
                    if (($i = $index[$ts] ?? null) !== null) {
                        $series[$k][$dir][$i] = round(($series[$k][$dir][$i] ?? 0) + $v);
                    }
                }
            }
        }

        $lat = [];
        if ($pingIds = array_values(array_unique(array_filter(array_column($panels, 'ping'))))) {
            foreach ($metrics->matrix('avg_over_time(antareja_ping_rtt_ms{device_id=~"' . implode('|', $pingIds) . '"}[' . $step . 's])', $start, $end, $step) as [$labels, $vals]) {
                $d = (int) ($labels['device_id'] ?? 0);
                $lat[$d] ??= $empty;
                foreach ($vals as $ts => $v) {
                    if (($i = $index[$ts] ?? null) !== null) {
                        $lat[$d][$i] = round($v, 2);
                    }
                }
            }
        }

        $tin = $tout = null;
        $nIsp = 0;
        foreach ($panels as $p) {
            $k = $p['d'] . ':' . $p['i'];
            $port = $names[$k] ?? null;
            $s = $series[$k] ?? [];
            $res['panels'][] = [
                'key' => $p['key'], 'title' => $p['title'] ?: ($devNames[$p['d']] ?? '?') . ' ' . ($port->name ?? ''),
                'port' => trim(($devNames[$p['d']] ?? '?') . ', ' . ($port ? $port->name . ($port->alias ? " ({$port->alias})" : '') : 'port ' . $p['i'])),
                'in' => $s['in'] ?? null, 'out' => $s['out'] ?? null,
                'lat' => $p['ping'] ? ($lat[$p['ping']] ?? null) : null,
                'cap' => $p['cap'] ?? ($port && $port->speed_bps ? (float) $port->speed_bps : null),
                'dev' => $p['d'],
            ];
            if ($p['isp']) {
                $nIsp++;
                foreach (['in' => &$tin, 'out' => &$tout] as $dir => &$acc) {
                    if (isset($s[$dir])) {
                        $acc ??= $empty;
                        foreach ($s[$dir] as $i => $v) {
                            if ($v !== null) {
                                $acc[$i] = ($acc[$i] ?? 0) + $v;
                            }
                        }
                    }
                }
                unset($acc);
            }
        }
        if ($nIsp > 1 && ($tin || $tout)) {
            $res['total'] = ['title' => 'Total bandwidth semua ISP', 'in' => $tin, 'out' => $tout, 'count' => $nIsp];
        }

        return response()->json($res)->header('Cache-Control', 'no-store');
    }

    public function edit()
    {
        $c = self::config();
        $c['auto'] = ! $c['ping'] && $c['isp'] && $c['ping_isp'] ? self::ispPingIds() : []; // yang tampil otomatis dari link ISP
        $devices = Device::orderBy('name')->get(['id', 'name', 'host']);
        $ports = DB::table('interfaces as i')->join('devices as d', 'd.id', '=', 'i.device_id')
            ->where(fn ($q) => $q->where('i.oper_up', true)->orWhereNotNull('i.alias'))
            ->where(fn ($q) => $q->whereNull('i.if_type')->orWhere('i.if_type', '<>', 24))
            ->orderBy('d.name')->orderBy('i.if_index')->limit(5000)
            ->get(['i.device_id', 'i.if_index', 'i.name', 'i.alias', 'd.name as dev'])->groupBy('dev');

        $fortiId = Device::where('category', 'firewall')->orderBy('id')->value('id'); // induk bawaan untuk target ping baru

        return view('globalview.edit', ['c' => $c, 'devices' => $devices, 'ports' => $ports, 'isps' => IspLink::orderBy('name')->get(), 'fortiId' => $fortiId,
            'targets' => Device::where('ping_target', true)->where('notes', 'Target ping Global view')->orderBy('name')->get(['id', 'name', 'host', 'status', 'last_rtt_ms'])]);
    }

    public function update(Request $request)
    {
        $v = $request->validate([
            'isp' => ['nullable', 'boolean'], 'ping_isp' => ['nullable', 'boolean'],
            'ping' => ['nullable', 'array', 'max:' . self::MAX_TILES], 'ping.*' => ['integer', 'exists:devices,id'],
            'uptime' => ['nullable', 'array', 'max:' . self::MAX_TILES], 'uptime.*' => ['integer', 'exists:devices,id'],
            'ports' => ['nullable', 'array', 'max:' . self::MAX_PORTS],
            'ports.*.port' => ['nullable', 'regex:/^\d+:\d+$/'],
            'ports.*.label' => ['nullable', 'string', 'max:60'],
            'new' => ['nullable', 'array', 'max:10'],
            'new.*.name' => ['nullable', 'required_with:new.*.host', 'string', 'max:255'],
            'new.*.host' => ['nullable', 'required_with:new.*.name', 'string', 'max:255', 'regex:/^[A-Za-z0-9.:_-]+$/'],
            'new.*.parent' => ['nullable', 'integer', 'exists:devices,id'],
            'drop' => ['nullable', 'array'], 'drop.*' => ['integer'],
        ], [], ['new.*.name' => 'nama target', 'new.*.host' => 'IP atau host']);
        // Target ping baru (mis. gateway ISP 103.x.x.x): dibuat sebagai perangkat ping saja, induknya FortiGate/router
        // agar ikut ditekan saat induk down. Host yang sudah terdaftar dipakai ulang.
        $pingNew = [];
        foreach ($v['new'] ?? [] as $n) {
            if (empty($n['host'])) {
                continue;
            }
            $dev = Device::where('host', $n['host'])->first();
            if (! $dev) {
                $dev = Device::create(['name' => trim($n['name']), 'host' => trim($n['host']), 'parent_id' => $n['parent'] ?? null,
                    'category' => 'other', 'enabled' => true, 'ping_enabled' => true, 'snmp_enabled' => false,
                    'notes' => 'Target ping Global view', 'ping_target' => true]);
                Audit::log('created', "Perangkat {$dev->name} ({$dev->host}) ditambahkan dari Global view (ping saja)", $dev);
            }
            $pingNew[] = $dev->id;
        }
        $v['ping'] = array_merge($v['ping'] ?? [], $pingNew);
        // Hapus target ping yang tidak dipakai lagi (hanya yang dibuat sebagai target ping, bukan perangkat biasa)
        foreach (Device::where('ping_target', true)->where('notes', 'Target ping Global view')->whereIn('id', array_map('intval', $v['drop'] ?? []))->get() as $dev) {
            Audit::log('deleted', "Target ping {$dev->name} ({$dev->host}) dihapus dari Global view", $dev);
            $dev->delete();
            $v['ping'] = array_values(array_diff($v['ping'], [$dev->id]));
        }
        $ports = [];
        foreach ($v['ports'] ?? [] as $p) {
            if (! empty($p['port'])) {
                [$d, $i] = array_map('intval', explode(':', $p['port']));
                $ports[] = ['d' => $d, 'i' => $i, 'label' => trim((string) ($p['label'] ?? ''))];
            }
        }
        $cfg = ['isp' => $request->boolean('isp'), 'ping_isp' => $request->has('ping_isp') ? $request->boolean('ping_isp') : true, 'ping' => array_values(array_unique(array_map('intval', $v['ping'] ?? []))),
            'uptime' => array_values(array_unique(array_map('intval', $v['uptime'] ?? []))), 'ports' => $ports];
        Setting::put('globalview', $cfg);
        Audit::log('globalview.update', 'Mengubah isi Global view');

        return redirect()->route('globalview')->with('status', 'Isi Global view disimpan.');
    }
}
