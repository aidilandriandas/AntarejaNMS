<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\Credentials;
use App\Services\Directory;
use App\Support\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function setup()
    {
        return view('auth.setup');
    }

    public function storeSetup(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:128'],
            'username' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9._-]+$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], ['username.regex' => 'Username hanya huruf kecil, angka, titik, garis bawah, atau strip.']);

        $user = DB::transaction(function () use ($data) {
            if (User::query()->lockForUpdate()->exists()) {
                abort(403, 'Setup sudah dilakukan.');
            }

            return User::create($data + ['role' => 'admin', 'active' => true]);
        });
        Cache::forever('antareja:has-users', true);
        Audit::log('setup', "Setup awal: akun admin {$user->username} dibuat", $user, null, $user->id);
        Auth::login($user, true);
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('ok', 'Selamat datang di ANTAREJA NMS. Mulai dengan menambahkan site dan perangkat.');
    }

    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request, Directory $directory)
    {
        $cred = $request->validate(['username' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'max:1024']]);
        $username = Str::lower(trim($cred['username']));
        $key = 'login:' . $username . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['username' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.']);
        }
        $user = Credentials::check($username, $cred['password'], $directory);
        if (! $user) {
            RateLimiter::hit($key, 60);
            Audit::log('login_failed', 'Login gagal untuk username "' . mb_substr($cred['username'], 0, 64) . '"');
            throw ValidationException::withMessages(['username' => 'Username atau password salah, atau akun nonaktif.']);
        }
        RateLimiter::clear($key);
        if ($user->totp_enabled_at) {
            // Password benar; masih perlu kode dari aplikasi autentikator. Belum login sampai kode benar.
            $request->session()->regenerate();
            $request->session()->put('2fa', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('login.2fa');
        }

        return $this->finishLogin($request, $user, $request->boolean('remember'));
    }

    private function finishLogin(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget('2fa');
        $user->forceFill(['last_login_at' => now()])->save();
        $request->session()->put('last_active', time());
        Audit::log('login', "{$user->username} login" . ($user->totp_enabled_at ? ' (2FA)' : '') . ($user->auth_source === 'ldap' ? ' lewat LDAP' : ''));

        return redirect()->intended(route('dashboard'));
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('2fa');
        if (! $p || time() - ($p['at'] ?? 0) > 300) {
            return null;
        }
        $u = User::find($p['id']);

        return $u && $u->active && $u->totp_enabled_at ? $u : null;
    }

    public function showTwoFactor(Request $request)
    {
        if (! $this->pending($request)) {
            return redirect()->route('login')->withErrors(['username' => 'Sesi login kedaluwarsa, ulangi dari awal.']);
        }

        return view('auth.two-factor');
    }

    /** Langkah kedua: kode 6 digit dari aplikasi autentikator, atau satu kode cadangan. */
    public function twoFactor(Request $request)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => 'Sesi login kedaluwarsa, ulangi dari awal.']);
        }
        $request->validate(['code' => ['required', 'string', 'max:32']]);
        $key = '2fa:' . $user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.']);
        }
        $ok = Credentials::verifyCode($user, (string) $request->input('code'));
        if (! $ok) {
            RateLimiter::hit($key, 300);
            Audit::log('login_failed', "Kode 2FA salah untuk {$user->username}", $user, null, $user->id);
            throw ValidationException::withMessages(['code' => 'Kode salah atau sudah dipakai. Pastikan jam di HP tepat.']);
        }
        RateLimiter::clear($key);

        return $this->finishLogin($request, $user, (bool) $request->session()->get('2fa.remember'));
    }

    public function logout(Request $request)
    {
        if ($request->user()) {
            Audit::log('logout', "{$request->user()->username} logout");
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
