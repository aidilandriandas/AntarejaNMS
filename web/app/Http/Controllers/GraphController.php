<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Site;
use App\Services\Metrics;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Grafik trafik semua perangkat dalam satu halaman: masuk di atas garis nol, keluar di bawah. */
class GraphController extends Controller
{
    public const PER_PAGE = 24;

    /** ifType port fisik: ethernet (6, 62, 69, 117), wifi (71), radio (188). Bridge, VLAN, LAG, loopback dilewati agar tidak terhitung dua kali. */
    public const PHYSICAL = [6, 62, 69, 117, 71, 188];

    public function index(Request $request)
    {
        $range = array_key_exists($request->query('range'), Metrics::RANGES) ? $request->query('range') : '24h';
        $q = Device::with('site:id,code')->where('enabled', true)->where('snmp_enabled', true)->search($request->query('q'));
        if ($s = $request->integer('site')) {
            $q->where('site_id', $s);
        }
        if ($c = $request->query('category')) {
            $q->where('category', $c);
        }
        $devices = $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('interfaces')->whereColumn('interfaces.device_id', 'devices.id'))
            ->orderBy('name')->paginate(self::PER_PAGE, ['id', 'name', 'host', 'site_id', 'category', 'status'])->withQueryString();

        return view('graphs.index', [
            'devices' => $devices,
            'range' => $range,
            'f' => $request->only(['q', 'site', 'category']),
            'sites' => Site::orderBy('code')->get(['id', 'code']),
        ]);
    }

    public function data(Request $request, Metrics $metrics): JsonResponse
    {
        $seconds = Metrics::RANGES[$request->query('range', '24h')] ?? Metrics::RANGES['24h'];
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($v) => (int) $v)->filter()->unique()->take(self::PER_PAGE);
        $ids = Device::whereIn('id', $ids)->pluck('id')->all(); // hanya perangkat yang boleh dilihat akun ini
        $end = time();
        $start = $end - $seconds;
        $step = max(60, intdiv($seconds, 240));
        $times = range($start - $start % $step + $step, $end - $end % $step, $step);
        $out = ['t' => $times, 'devices' => []];
        if (! $ids) {
            return response()->json($out);
        }

        // Port yang dijumlahkan per perangkat: port fisik; bila ifType tidak diketahui, semua kecuali loopback (24).
        $ports = [];
        foreach (DB::table('interfaces')->whereIn('device_id', $ids)->get(['device_id', 'if_index', 'if_type']) as $p) {
            $ports[$p->device_id]['all'][$p->if_index] = $p->if_type !== 24;
            if (in_array($p->if_type, self::PHYSICAL, true)) {
                $ports[$p->device_id]['phys'][$p->if_index] = true;
            }
        }
        $pick = fn (int $dev, int $if) => isset($ports[$dev]['phys']) ? isset($ports[$dev]['phys'][$if]) : ($ports[$dev]['all'][$if] ?? false);

        $win = max(2 * $step, 600) . 's';
        $sel = 'device_id=~"' . implode('|', $ids) . '"';
        $index = array_flip($times);
        foreach (['in' => 'antareja_if_in_octets_total', 'out' => 'antareja_if_out_octets_total'] as $dir => $metric) {
            foreach ($metrics->matrix("rate({$metric}{{$sel}}[{$win}]) * 8", $start, $end, $step) as [$labels, $vals]) {
                $dev = (int) ($labels['device_id'] ?? 0);
                if (! $pick($dev, (int) ($labels['if_index'] ?? -1))) {
                    continue;
                }
                $out['devices'][$dev][$dir] ??= array_fill(0, count($times), null);
                foreach ($vals as $ts => $v) {
                    if (($i = $index[$ts] ?? null) !== null) {
                        $out['devices'][$dev][$dir][$i] = round(($out['devices'][$dev][$dir][$i] ?? 0) + $v);
                    }
                }
            }
        }

        return response()->json($out);
    }
}
