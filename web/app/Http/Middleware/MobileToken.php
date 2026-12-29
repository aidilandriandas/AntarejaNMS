<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentikasi aplikasi Android: "Authorization: Bearer amb_...". Pengguna dipasang ke Auth sehingga hak akses
 * per site dan gate berlaku sama seperti di web. Akun nonaktif atau sesi dicabut langsung ditolak.
 */
class MobileToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $raw = (string) $request->bearerToken();
        $s = strlen($raw) === 48 && str_starts_with($raw, 'amb_')
            ? DB::table('mobile_sessions')->where('token_hash', hash('sha256', $raw))->whereNull('revoked_at')->first() : null;
        $user = $s ? User::find($s->user_id) : null;
        if (! $user || ! $user->active) {
            return response()->json(['error' => 'sesi tidak valid, login ulang'], 401, ['WWW-Authenticate' => 'Bearer']);
        }
        $ver = mb_substr((string) $request->header('X-Antareja-App', (string) $s->app_version), 0, 32) ?: null;
        if (! $s->last_seen_at || now()->diffInSeconds($s->last_seen_at, true) > 60 || $s->last_ip !== $request->ip() || $ver !== $s->app_version) {
            DB::table('mobile_sessions')->where('id', $s->id)->update(['last_seen_at' => now(), 'last_ip' => $request->ip(), 'app_version' => $ver]);
        }
        Auth::setUser($user);
        $request->attributes->set('mobile_session_id', $s->id);

        $res = $next($request);
        $res->headers->set('Cache-Control', 'no-store');
        $res->headers->set('X-Content-Type-Options', 'nosniff');

        return $res;
    }
}
