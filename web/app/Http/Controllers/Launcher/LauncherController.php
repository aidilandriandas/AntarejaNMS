<?php

namespace App\Http\Controllers\Launcher;

use App\Http\Controllers\Controller;
use App\Models\WebLink;

/** Dashboard: tombol ke Command Center dan web lain yang ditambahkan sendiri. */
class LauncherController extends Controller
{
    public function __invoke()
    {
        return view('launcher.index', [
            'notices' => \App\Models\CcNotice::onScreen()->count(),
            'links' => WebLink::orderBy('sort')->orderBy('name')->get(),
        ]);
    }
}
