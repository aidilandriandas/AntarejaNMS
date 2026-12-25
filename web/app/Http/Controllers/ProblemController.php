<?php

namespace App\Http\Controllers;

use App\Models\Problem;
use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProblemController extends Controller
{
    public function index(Request $request)
    {
        $history = $request->query('tab') === 'riwayat';
        $q = Problem::with(array_merge(['device.site', 'acker'], \App\Support\Fitur::on('insiden') ? ['incidents:id,status'] : []));
        $history ? $q->whereNotNull('resolved_at')->orderByDesc('resolved_at') : $q->open()->triage();
        if ($sev = $request->query('severity')) {
            $q->where('severity', $sev);
        }
        if ($site = $request->query('site')) {
            $q->whereHas('device', fn ($d) => $d->where('site_id', $site));
        }
        if ($request->query('ack') === 'belum') {
            $q->whereNull('acked_at')->whereNull('suppressed');
        }
        if ($term = $request->query('q')) {
            $q->whereHas('device', fn ($d) => $d->search($term));
        }

        $problems = $q->paginate(50)->withQueryString();
        $impactLines = [];
        $downIds = $problems->filter(fn ($p) => $p->kind === 'down' && ! $p->resolved_at && ! $p->suppressed)->pluck('device_id')->unique();
        if ($downIds->isNotEmpty() && \App\Support\SiteScope::current() === null) { // dampak lintas site tidak ditampilkan ke akun terbatas
            $impact = new \App\Services\Impact;
            foreach ($downIds as $id) {
                $impactLines[$id] = \App\Services\Impact::line($impact->of([$id]));
            }
        }

        $runbooks = \App\Models\Runbook::where('enabled', true)->get();
        $runbookFor = [];
        if ($runbooks->isNotEmpty()) {
            foreach ($problems as $p) {
                if ($p->device && ($rb = \App\Models\Runbook::best($runbooks, $p->device, $p->kind))) {
                    $runbookFor[$p->id] = $rb;
                }
            }
        }

        return view('problems.index', [
            'runbookFor' => $runbookFor,
            'impactLines' => $impactLines,
            'problems' => $problems,
            'history' => $history,
            'sites' => Site::orderBy('code')->get(),
            'openCount' => Problem::open()->count(),
        ]);
    }

    public function ack(Request $request, Problem $problem)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        abort_if($problem->resolved_at !== null, 422, 'Problem sudah selesai.');
        $problem->forceFill(['acked_at' => now(), 'acked_by' => $request->user()->id, 'ack_note' => $data['note'] ?? null])->save();
        Audit::log('ack', "ACK problem #{$problem->id}: {$problem->title}" . (! empty($data['note']) ? ", {$data['note']}" : ''), $problem);

        return back()->with('ok', 'Problem di-ACK. Eskalasi untuk problem ini dihentikan.');
    }

    /** Problem "kecepatan port turun": jadikan kecepatan sekarang patokan normal (perubahan disengaja). */
    public function acceptSpeed(Problem $problem)
    {
        abort_unless($problem->kind === 'port_speed' && $problem->if_index !== null, 404);
        abort_if($problem->resolved_at !== null, 422, 'Problem sudah selesai.');
        $n = DB::table('interfaces')->where('device_id', $problem->device_id)->where('if_index', $problem->if_index)
            ->where('speed_bps', '>', 0)->update(['speed_max' => DB::raw('speed_bps')]);
        abort_if($n === 0, 422, 'Kecepatan port belum terbaca.');
        Audit::log('updated', "Kecepatan normal port diterima dari problem #{$problem->id}: {$problem->title}", $problem);

        return back()->with('ok', 'Kecepatan sekarang dipakai sebagai patokan. Problem selesai sendiri dalam satu menit.');
    }

    public function unack(Problem $problem)
    {
        abort_if($problem->resolved_at !== null, 422);
        $problem->forceFill(['acked_at' => null, 'acked_by' => null, 'ack_note' => null])->save();
        Audit::log('unack', "ACK problem #{$problem->id} dibatalkan", $problem);

        return back()->with('ok', 'ACK dibatalkan.');
    }
}
