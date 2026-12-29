<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/** Pemeriksaan password dan kode 2FA, dipakai login web dan login aplikasi Android. */
class Credentials
{
    /**
     * Akun lokal: password di database. Akun LDAP (atau username yang belum ada saat LDAP aktif): server direktori.
     * Akun admin lokal tetap bisa masuk walau server LDAP mati (akses darurat).
     */
    public static function check(string $username, string $password, Directory $directory): ?User
    {
        $user = User::where('username', $username)->first();
        if ($user && $user->auth_source === 'local') {
            try {
                return $user->active && Hash::check($password, $user->password) ? $user : null;
            } catch (\RuntimeException) {
                return null; // password tersimpan bukan bcrypt (mis. akun impor/contoh yang belum diberi password): tolak, jangan error 500
            }
        }
        if (! (Directory::config()['enabled'] ?? false)) {
            return null;
        }
        try {
            $d = $directory->authenticate($username, $password);
        } catch (\Throwable $e) {
            report($e);
            Audit::log('login_failed', 'Server LDAP tidak bisa dipakai saat login "' . mb_substr($username, 0, 64) . '": ' . mb_substr($e->getMessage(), 0, 200));

            return null;
        }
        if (! $d) {
            return null;
        }
        if (! $d['role']) {
            Audit::log('login_failed', "Login LDAP \"{$username}\" ditolak: bukan anggota grup ANTAREJA mana pun");

            return null;
        }
        if ($user && ! $user->active) {
            return null; // dinonaktifkan admin ANTAREJA: tetap ditolak walau akun direktori aktif
        }
        $user ??= new User(['username' => $username, 'active' => true]);
        $changes = $user->exists && $user->role !== $d['role'] ? ['role' => [$user->role, $d['role']]] : null;
        $user->forceFill(['name' => mb_substr($d['name'], 0, 128), 'email' => $d['email'] ? mb_substr($d['email'], 0, 255) : $user->email, 'role' => $d['role'],
            'auth_source' => 'ldap', 'ldap_dn' => mb_substr($d['dn'], 0, 500), 'password' => $user->password ?: Str::random(64)]);
        $new = ! $user->exists;
        $user->save();
        if ($new) {
            Audit::log('created', "Akun {$username} dibuat dari LDAP (peran {$d['role']})", $user, null, $user->id);
        } elseif ($changes) {
            Audit::log('updated', "Peran {$username} diperbarui dari grup LDAP", $user, $changes, $user->id);
        }

        return $user;
    }

    /** Kode 6 digit dari aplikasi autentikator, atau satu kode cadangan (sekali pakai). */
    public static function verifyCode(User $user, string $code): bool
    {
        $code = trim($code);
        $ok = false;
        if (preg_match('/^\d[\d ]{4,}\d$/', $code)) {
            // kunci baris supaya dua permintaan bersamaan tidak sama-sama menerima kode yang sama
            DB::transaction(function () use ($user, $code, &$ok) {
                $u = User::whereKey($user->id)->lockForUpdate()->first();
                $step = Totp::verify(Crypt::decryptString($u->totp_secret_enc), $code, $u->totp_last_step);
                if ($step !== null) {
                    $u->forceFill(['totp_last_step' => $step])->save();
                    $ok = true;
                }
            });
        } else {
            $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
            $codes = (array) ($user->totp_recovery ?? []);
            foreach ($codes as $i => $hash) {
                if ($norm !== '' && Hash::check($norm, $hash)) {
                    unset($codes[$i]);
                    $user->forceFill(['totp_recovery' => array_values($codes)])->save();
                    Audit::log('updated', "{$user->username} memakai kode cadangan 2FA (sisa " . count($codes) . ')', $user, null, $user->id);
                    $ok = true;
                    break;
                }
            }
        }

        return $ok;
    }
}
