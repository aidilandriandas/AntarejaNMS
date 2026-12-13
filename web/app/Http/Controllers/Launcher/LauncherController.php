<?php

namespace App\Http\Controllers\Launcher;

use App\Http\Controllers\Controller;
use App\Models\Job;
use App\Models\WebLink;
use Illuminate\Support\Facades\DB;

/** Dashboard: tombol ke aplikasi tim (Job) dan web lain yang ditambahkan sendiri. */
class LauncherController extends Controller
{
    public function __invoke()
    {
        $jobs = DB::table('jobs')->selectRaw("
            count(*) FILTER (WHERE status = 'progress') AS progress,
            count(*) FILTER (WHERE status IN ('pending','waiting')) AS queue,
            count(*) FILTER (WHERE status IN ('pending','progress','waiting') AND due_date < current_date) AS overdue")->first();

        return view('launcher.index', [
            'jobs' => $jobs,
            'notices' => \App\Models\CcNotice::onScreen()->count(),
            'links' => WebLink::orderBy('sort')->orderBy('name')->get(),
        ]);
    }
}
