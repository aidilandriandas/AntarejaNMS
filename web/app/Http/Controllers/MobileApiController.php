<?php

namespace App\Http\Controllers;

use App\Models\Problem;
use App\Models\User;
use App\Services\Audit;
use App\Services\Credentials;
use App\Services\Directory;
use App\Support\Fitur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** API untuk aplikasi Android ANTAREJA: login, problem aktif, riwayat down, ACK. */
class MobileApiController extends Controller
{
    public function login(Request $request, Directory $directory): JsonResponse
    {
        $d = $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
            'code' => ['nullable', 'string', 'max:32'],
            'device' => ['nullable', 'string', 'max:128'],
        ]);
        $username = Str::lower(trim($d['username']));
        $key = 'login:' . $username . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['error' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.'], 429);
        }
        $user = Credentials::check($username, $d['password'], $directory);
        if (! $user) {
            RateLimiter::hit($key, 60);
            Audit::log('login_failed', 'Login aplikasi Android gagal untuk username "' . mb_substr($d['username'], 0, 64) . '"');

            return response()->json(['error' => 'Username atau password salah, atau akun nonaktif.'], 401);
        }
        if ($user->totp_enabled_at) {
            if (trim((string) ($d['code'] ?? '')) === '') {
                return response()->json(['need_code' => true, 'error' => 'Masukkan kode 2FA dari aplikasi autentikator.'], 401);
            }
            $ck = '2fa:' . $user->id;
            if (RateLimiter::tooManyAttempts($ck, 5)) {
                return response()->json(['need_code' => true, 'error' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($ck) . ' detik.'], 429);
            }
            if (! Credentials::verifyCode($user, (string) $d['code'])) {
                RateLimiter::hit($ck, 300);
                Audit::log('login_failed', "Kode 2FA salah di aplikasi Android untuk {$user->username}", $user, null, $user->id);

                return response()->json(['need_code' => true, 'error' => 'Kode salah atau sudah dipakai. Pastikan jam di HP tepat.'], 401);
            }
            RateLimiter::clear($ck);
        }
        RateLimiter::clear($key);
        $token = 'amb_' . Str::random(44);
        $device = trim((string) ($d['device'] ?? '')) ?: 'HP Android';
        DB::table('mobile_sessions')->insert(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'device_name' => mb_substr($device, 0, 128),
            'app_version' => mb_substr((string) $request->header('X-Antareja-App', ''), 0, 32) ?: null, 'last_seen_at' => now(), 'last_ip' => $request->ip()]);
        $user->forceFill(['last_login_at' => now()])->save();
        Audit::log('login', "{$user->username} login di aplikasi Android ({$device})", $user, null, $user->id);

        return response()->json(['token' => $token, 'user' => $this->me($user)]);
    }

    public function logout(Request $request): JsonResponse
    {
        DB::table('mobile_sessions')->where('id', $request->attributes->get('mobile_session_id'))->update(['revoked_at' => now()]);
        Audit::log('logout', Auth::user()->username . ' keluar dari aplikasi Android');

        return response()->json(['ok' => true]);
    }

    public function profile(): JsonResponse
    {
        return response()->json(['user' => $this->me(Auth::user())]);
    }

    /** Versi APK terbaru di server, untuk pembaruan otomatis di aplikasi (APK diunduh dari jalur unduhan biasa). */
    public function app(): JsonResponse
    {
        $a = \App\Services\MobileApk::current();

        return response()->json(['app' => $a ? [
            'version' => $a->version, 'size' => $a->size, 'sha256' => $a->sha256,
            'path' => parse_url(route('mobile.download'), PHP_URL_PATH),
        ] : null]);
    }

    /** Problem aktif (sudah terfilter site akun). Diambil aplikasi tiap 30 detik. */
    /** Problem aktif. ?jenis=down hanya perangkat yang tidak menjawab ping (dipakai aplikasi Android). */
    public function problems(Request $request): JsonResponse
    {
        $rows = Problem::query()->with(['device:id,name,host,site_id', 'device.site:id,code', 'acker:id,name'])
            ->whereNull('resolved_at')->when($request->query('jenis') === 'down', fn ($q) => $q->where('kind', 'down'))
            ->orderByDesc('started_at')->limit(300)->get();

        return response()->json(['at' => now()->toIso8601String(), 'problems' => $rows->map(fn (Problem $p) => $this->problem($p))->values()]);
    }

    /** Riwayat down (perangkat tidak menjawab ping) beberapa hari terakhir. */
    public function downs(Request $request): JsonResponse
    {
        $days = max(1, min(31, $request->integer('hari', 7)));
        $rows = Problem::query()->with(['device:id,name,host,site_id', 'device.site:id,code'])->where('kind', 'down')
            ->where(fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>=', now()->subDays($days)))
            ->orderByRaw('resolved_at IS NOT NULL')->orderByDesc('started_at')->limit(300)->get();

        return response()->json(['days' => $days, 'downs' => $rows->map(fn (Problem $p) => $this->problem($p) + [
            'duration_s' => (int) $p->started_at->diffInSeconds($p->resolved_at ?? now(), true),
        ])->values()]);
    }

    public function ack(Request $request, int $id): JsonResponse
    {
        $user = Auth::user();
        if (! Fitur::ack() || ! Gate::forUser($user)->allows('ack-problems')) {
            return response()->json(['error' => 'Akun ini tidak bisa ACK problem.'], 403);
        }
        $note = mb_substr(trim((string) $request->input('note', '')), 0, 500);
        $p = Problem::query()->find($id); // scope site ikut berlaku
        if (! $p) {
            return response()->json(['error' => 'Problem tidak ditemukan.'], 404);
        }
        if ($p->resolved_at !== null) {
            return response()->json(['error' => 'Problem sudah selesai.'], 422);
        }
        if (! $p->acked_at) {
            $p->forceFill(['acked_at' => now(), 'acked_by' => $user->id, 'ack_note' => $note !== '' ? $note : null])->save();
            Audit::log('ack', "ACK problem #{$p->id} dari aplikasi Android: {$p->title}" . ($note !== '' ? ", {$note}" : ''), $p);
        }

        return response()->json(['ok' => true, 'problem' => $this->problem($p->fresh(['device.site', 'acker']))]);
    }

    private function me(User $u): array
    {
        return ['name' => $u->name, 'username' => $u->username, 'role' => $u->role,
            'can_ack' => Fitur::ack() && Gate::forUser($u)->allows('ack-problems')];
    }

    private function problem(Problem $p): array
    {
        return ['id' => $p->id, 'severity' => $p->severity, 'title' => $p->title, 'detail' => $p->detail, 'kind' => $p->kind,
            'device' => $p->device?->name, 'host' => $p->device?->host, 'site' => $p->device?->site?->code,
            'started_at' => $p->started_at?->toIso8601String(), 'resolved_at' => $p->resolved_at?->toIso8601String(),
            'acked_at' => $p->acked_at?->toIso8601String(), 'acked_by' => $p->acker?->name, 'suppressed' => $p->suppressed];
    }
}
