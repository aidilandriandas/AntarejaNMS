<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Halaman Aplikasi Android: unduh APK, sidik jari sertifikat server, dan HP yang sedang login. */
class MobileAppController extends Controller
{
    public function index(Request $request)
    {
        $admin = $request->user()->isAdmin();
        $sessions = DB::table('mobile_sessions as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->whereNull('m.revoked_at')->when(! $admin, fn ($q) => $q->where('m.user_id', $request->user()->id))
            ->orderByDesc('m.last_seen_at')->get(['m.id', 'm.device_name', 'm.app_version', 'm.created_at', 'm.last_seen_at', 'm.last_ip', 'u.name as user', 'u.username']);

        return view('mobile.index', [
            'apk' => DB::table('mobile_apk')->first(['version', 'size', 'sha256', 'uploaded_at']),
            'fingerprint' => self::fingerprint(),
            'serverUrl' => rtrim((string) config('app.url'), '/'),
            'sessions' => $sessions,
            'admin' => $admin,
        ]);
    }

    /** Sidik jari SHA-256 sertifikat HTTPS server, untuk dicocokkan saat aplikasi pertama kali tersambung. */
    public static function fingerprint(): ?string
    {
        $path = (string) env('ANTAREJA_TLS_CERT', '/opt/docker/etc/nginx/ssl/server.crt');
        $pem = is_readable($path) ? @file_get_contents($path) : false;
        $fp = $pem ? @openssl_x509_fingerprint($pem, 'sha256') : false;

        return $fp ? implode(':', str_split(strtoupper($fp), 2)) : null;
    }

    public function revoke(Request $request, int $id)
    {
        $s = DB::table('mobile_sessions')->where('id', $id)->whereNull('revoked_at')->first();
        abort_unless($s && ($s->user_id === $request->user()->id || $request->user()->isAdmin()), 404);
        DB::table('mobile_sessions')->where('id', $id)->update(['revoked_at' => now()]);
        $owner = DB::table('users')->where('id', $s->user_id)->value('username');
        Audit::log('updated', "Login aplikasi Android dicabut: {$s->device_name} milik {$owner}");

        return back()->with('ok', "Login di {$s->device_name} dicabut. HP itu harus login ulang.");
    }

    public function upload(Request $request)
    {
        $d = $request->validate([
            'version' => ['required', 'string', 'max:32', 'regex:/^[0-9A-Za-z.+-]+$/'],
            'apk' => ['required', 'file', 'max:51200'],
        ], ['apk.max' => 'Ukuran APK maksimal 50 MB.'], ['version' => 'versi', 'apk' => 'file APK']);
        $path = $d['apk']->getRealPath();
        $bytes = (string) file_get_contents($path);
        if (! str_ends_with(strtolower($d['apk']->getClientOriginalName()), '.apk') || ! str_starts_with($bytes, "PK\x03\x04")) {
            return back()->withErrors(['apk' => 'File bukan APK Android.'])->withInput();
        }
        $sha = hash('sha256', $bytes);
        DB::statement("INSERT INTO mobile_apk (id, version, size, sha256, data, uploaded_by, uploaded_at) VALUES (1, ?, ?, ?, decode(?, 'base64'), ?, now())
            ON CONFLICT (id) DO UPDATE SET version = EXCLUDED.version, size = EXCLUDED.size, sha256 = EXCLUDED.sha256, data = EXCLUDED.data,
            uploaded_by = EXCLUDED.uploaded_by, uploaded_at = EXCLUDED.uploaded_at", [$d['version'], strlen($bytes), $sha, base64_encode($bytes), $request->user()->id]);
        Audit::log('updated', "APK aplikasi Android versi {$d['version']} diunggah (" . round(strlen($bytes) / 1048576, 1) . " MB, sha256 {$sha})");

        return back()->with('ok', "APK versi {$d['version']} siap diunduh.");
    }

    /** Unduh APK. Terbuka tanpa login supaya HP bisa mengunduh langsung dari browser. */
    public function download()
    {
        $a = DB::table('mobile_apk')->first(['version', 'sha256']);
        abort_unless($a, 404);
        $etag = '"' . $a->sha256 . '"';
        if (request()->header('If-None-Match') === $etag) {
            return response('', 304, ['ETag' => $etag]);
        }
        $b = DB::selectOne("SELECT encode(data, 'base64') AS b FROM mobile_apk WHERE id = 1")->b;

        return response(base64_decode(str_replace(["\n", "\r"], '', $b)), 200, [
            'Content-Type' => 'application/vnd.android.package-archive', 'ETag' => $etag, 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'attachment; filename="antareja-' . $a->version . '.apk"', 'Cache-Control' => 'no-cache',
        ]);
    }
}
