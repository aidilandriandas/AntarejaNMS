<?php

namespace App\Http\Controllers\Kerja;

use App\Http\Controllers\Controller;
use App\Models\Job;
use Illuminate\Http\Request;

/** Dashboard pekerjaan: ringkasan job yang berjalan, tertunda, dan lewat tenggat. */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $mine = $request->boolean('saya');
        $base = fn () => Job::query()->with('assignee:id,name', 'site:id,code')
            ->when($mine, fn ($q) => $q->where('assignee_id', $request->user()->id));

        $counts = $base()->toBase()->selectRaw("
            count(*) FILTER (WHERE status = 'pending') AS pending,
            count(*) FILTER (WHERE status = 'progress') AS progress,
            count(*) FILTER (WHERE status = 'waiting') AS waiting,
            count(*) FILTER (WHERE status IN ('pending','progress','waiting') AND due_date < CURRENT_DATE) AS overdue,
            count(*) FILTER (WHERE status = 'done' AND done_at >= now() - interval '7 days') AS done7")->first();

        return view('kerja.dashboard', [
            'mine' => $mine,
            'counts' => $counts,
            'attention' => $base()->open()->whereNotNull('due_date')->whereDate('due_date', '<=', today()->addDays(3))->triage()->limit(10)->get(),
            'progress' => $base()->where('status', 'progress')->triage()->limit(12)->get(),
            'queue' => $base()->whereIn('status', ['pending', 'waiting'])->triage()->limit(12)->get(),
            'done' => $base()->where('status', 'done')->where('done_at', '>=', now()->subDays(7))->orderByDesc('done_at')->limit(8)->get(),
        ]);
    }
}
