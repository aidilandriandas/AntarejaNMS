<?php

namespace App\Http\Middleware;

use App\Support\Fitur;
use Closure;
use Illuminate\Http\Request;

/** Halaman fitur opsional yang sedang dimatikan dianggap tidak ada (404). */
class RequireFitur
{
    public function handle(Request $request, Closure $next, string $name)
    {
        abort_unless(Fitur::on($name), 404);

        return $next($request);
    }
}
