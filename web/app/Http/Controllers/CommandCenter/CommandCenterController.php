<?php

namespace App\Http\Controllers\CommandCenter;

use App\Http\Controllers\Controller;
use App\Http\Controllers\MapController;
use App\Http\Controllers\SystemController;
use App\Models\Camera;
use App\Models\CcNotice;
use App\Models\Device;
use App\Models\OncallSlot;
use App\Models\Problem;
use App\Models\Site;
use App\Services\Go2rtc;
use App\Support\Fitur;
use App\Support\Wireless;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Command Center tambang: layar video wall yang menggabungkan status per area, peta, CCTV bergantian,
 * problem, dan info operasional (blasting, cuaca, jalan, K3) dari data ANTAREJA sendiri.
 */
class CommandCenterController extends Controller
{
    public function index(Go2rtc $go2rtc)
    {
        $cams = Camera::with('site:id,code')->where('enabled', true)->orderBy('sort')->orderBy('name')->get();
        foreach ($cams as $c) {
            $go2rtc->ensure($c, 'sub'); // gambar diam dari sub-stream supaya ringan
        }

        return view('command-center.index', [
            'mapLayers' => MapController::layers(),
            'hasGeo' => Site::whereNotNull('lat')->exists() || Device::whereNotNull('lat')->exists(),
        ]);
    }

    public function data(): JsonResponse
    {
        $devices = Device::where('enabled', true)->get(['id', 'site_id', 'status', 'category']);
        $up = $devices->where('status', 'up')->count();
        $down = $devices->where('status', 'down')->count();

        $open = Problem::open()->whereNull('suppressed')->get(['id', 'device_id', 'severity', 'acked_at']);
        $siteOf = $devices->pluck('site_id', 'id');
        $critN = $open->whereIn('severity', ['high', 'disaster'])->whereNull('acked_at')->count();

        $cams = Camera::with(['site:id,code', 'device:id,status'])->where('enabled', true)->orderBy('sort')->orderBy('name')
            ->get(['id', 'name', 'site_id', 'device_id', 'health', 'sort']);
        $camBad = fn ($c) => $c->device?->status === 'down' ? 'Perangkat down'
            : ($c->health && $c->health !== 'ok' ? (Camera::HEALTH[$c->health][0] ?? null) : null);

        $radio = Wireless::query()->get(['w.device_id', 'w.mac', 'w.connected', 'w.signal_dbm', 'w.remote_device_id']);
        $pair = fn ($w) => $w->remote_device_id ? min($w->device_id, $w->remote_device_id) . '-' . max($w->device_id, $w->remote_device_id) : "{$w->device_id}/{$w->mac}";
        $radioLost = $radio->where('connected', false);

        // Ringkasan per area (site), yang paling parah di atas
        $areas = Site::orderBy('code')->get(['id', 'code', 'name'])->map(function ($s) use ($devices, $open, $siteOf, $cams, $camBad, $radioLost) {
            $d = $devices->where('site_id', $s->id);
            if ($d->isEmpty()) {
                return null;
            }
            $dn = $d->where('status', 'down')->count();
            $pr = $open->filter(fn ($p) => ($siteOf[$p->device_id] ?? null) === $s->id)->count();
            $c = $cams->where('site_id', $s->id);
            $cb = $c->filter(fn ($x) => $camBad($x) !== null)->count();
            $rl = $radioLost->filter(fn ($w) => ($siteOf[$w->device_id] ?? null) === $s->id)->count();
            $state = $dn > 0 ? 'down' : ($pr > 0 || $cb > 0 || $rl > 0 ? 'warn' : 'ok');

            return ['code' => $s->code, 'name' => $s->name, 'state' => $state, 'devices' => $d->count(), 'down' => $dn, 'problems' => $pr,
                'cams' => $c->count(), 'cams_bad' => $cb, 'radio_lost' => $rl, 'url' => route('devices.index', ['site' => $s->id])];
        })->filter()->sortBy(fn ($a) => [['down' => 0, 'warn' => 1, 'ok' => 2][$a['state']], -$a['down'], -$a['problems'], $a['code']])->values();

        [$stale, , $beat] = SystemController::brief();
        $alarm = match (true) {
            $stale => ['level' => 'crit', 'text' => 'Collector tidak melapor' . ($beat ? ' sejak ' . $beat->format('H.i') : '') . ', data usang'],
            $down > 0 && $critN > 0 => ['level' => 'crit', 'text' => "{$down} perangkat down, {$critN} problem High/Disaster"],
            $down > 0 => ['level' => 'crit', 'text' => "{$down} perangkat down"],
            $open->isNotEmpty() => ['level' => 'warn', 'text' => $open->count() . ' problem aktif'],
            default => ['level' => 'ok', 'text' => 'Semua sistem normal'],
        };

        $problems = Problem::open()->whereNull('suppressed')->with('device.site')->triage()->limit(12)->get()
            ->map(fn ($p) => ['title' => $p->title, 'tone' => $p->sevTone(), 'sev' => $p->sevLabel(), 'device' => $p->device?->name,
                'site' => $p->device?->site?->code, 'since' => $p->started_at->toIso8601String(), 'acked' => (bool) $p->acked_at])->values();

        $notices = CcNotice::onScreen()->with('site:id,code,name')->orderByRaw("CASE level WHEN 'crit' THEN 0 WHEN 'warn' THEN 1 ELSE 2 END")
            ->orderBy('starts_at')->limit(12)->get()
            ->map(fn ($n) => ['id' => $n->id, 'kind' => $n->kind, 'kind_label' => $n->kindLabel(), 'level' => $n->level, 'title' => $n->title,
                'detail' => $n->detail, 'site' => $n->site?->code, 'phase' => $n->phase(),
                'starts' => $n->starts_at->toIso8601String(), 'ends' => $n->ends_at?->toIso8601String()])->values();

        $jobs = DB::table('jobs')->selectRaw("count(*) FILTER (WHERE status = 'progress') AS progress,
            count(*) FILTER (WHERE status IN ('pending','progress','waiting') AND due_date < current_date) AS overdue")->first();

        $oc = OncallSlot::brief();

        return response()->json([
            'time' => now()->toIso8601String(),
            'alarm' => $alarm,
            'kpi' => [
                'availability' => ($up + $down) ? round($up / ($up + $down) * 100, 2) : null,
                'devices' => $devices->count(), 'up' => $up, 'down' => $down,
                'cams' => $cams->count(), 'cams_ok' => $cams->filter(fn ($c) => $camBad($c) === null)->count(),
                'radio' => $radio->unique($pair)->count(), 'radio_lost' => $radioLost->unique($pair)->count(),
                'radio_weak' => $radio->where('connected', true)->filter(fn ($w) => $w->signal_dbm !== null && $w->signal_dbm <= Wireless::SIGNAL_WARN)->unique($pair)->count(),
                'problems' => $open->count(), 'crit' => $critN,
                'incidents' => DB::table('incidents')->whereIn('status', ['open', 'handling'])->count(),
                'jobs' => (int) $jobs->progress, 'jobs_overdue' => (int) $jobs->overdue,
            ],
            'ack' => Fitur::ack(),
            'areas' => $areas,
            'problems' => $problems,
            'notices' => $notices,
            'cams' => $cams->map(fn ($c) => ['name' => $c->name, 'site' => $c->site?->code, 'snap' => $c->streamName('sub'), 'bad' => $camBad($c)])->values(),
            'oncall' => $oc['now']->map(fn ($o) => ['name' => $o['name'], 'until' => $o['until']->format('H.i')])->values(),
        ]);
    }
}
