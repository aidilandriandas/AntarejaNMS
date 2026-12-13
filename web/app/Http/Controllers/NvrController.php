<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Models\Device;
use App\Models\NvrSource;
use App\Services\Collector;
use Illuminate\Http\Request;

/**
 * Kamera di NVR: ANTAREJA membaca daftar kamera dari NVR Hikvision (ISAPI, hanya baca) lalu menambahkan kameranya
 * sebagai perangkat dan entri CCTV. Tidak ada setelan yang dikirim ke NVR.
 */
class NvrController extends Controller
{
    public function save(Request $request, Device $device, Collector $collector)
    {
        $d = $request->validate([
            'profile_id' => ['required', 'integer', 'exists:camera_profiles,id'],
            'http_port' => ['required', 'integer', 'between:1,65535'],
        ], ['profile_id.required' => 'Pilih profil login yang berisi user dan password NVR.']);
        $src = NvrSource::firstOrNew(['device_id' => $device->id]);
        $new = ! $src->exists;
        $src->fill($d + [
            'device_id' => $device->id,
            'https' => $request->boolean('https'),
            'enabled' => $request->boolean('enabled', true),
            'auto_add' => $request->boolean('auto_add'),
            'add_cctv' => $request->boolean('add_cctv'),
        ])->save();
        Audit::log($new ? 'created' : 'updated', "Baca kamera dari NVR {$device->name} " . ($new ? 'diaktifkan' : 'diubah'), $device);
        if (! $src->enabled) {
            return back()->with('ok', "Setelan NVR {$device->name} disimpan. Pembacaan dimatikan.");
        }

        return $this->read($device, $collector, 'Setelan disimpan. ');
    }

    public function run(Device $device, Collector $collector)
    {
        abort_unless(NvrSource::whereKey($device->id)->exists(), 404);

        return $this->read($device, $collector, '');
    }

    public function destroy(Device $device)
    {
        NvrSource::whereKey($device->id)->delete();
        \Illuminate\Support\Facades\DB::table('nvr_channels')->where('nvr_device_id', $device->id)->delete();
        Audit::log('deleted', "Baca kamera dari NVR {$device->name} dimatikan", $device);

        return back()->with('ok', "Pembacaan kamera dari NVR {$device->name} dihapus. Perangkat dan CCTV yang sudah ditambahkan tetap ada.");
    }

    /**
     * Isian "Kamera di NVR" dari form tambah/ubah perangkat. Null bila bukan NVR atau tidak dipilih.
     * Dipanggil sebelum perangkat disimpan supaya galat validasi tidak meninggalkan data setengah jadi.
     */
    public static function validateForm(Request $request, Device $device): ?array
    {
        if ($device->category !== 'nvr' || ! $request->filled('nvr_login') || ! $request->user()?->can('manage-devices')) {
            return null;
        }
        $new = $request->input('nvr_login') === 'new';

        return $request->validate([
            'nvr_login' => $new ? ['required', 'in:new'] : ['required', 'integer', 'exists:camera_profiles,id'],
            'nvr_user' => $new ? ['required', 'string', 'max:64'] : ['nullable'],
            'nvr_pass' => $new ? ['required', 'string', 'max:128'] : ['nullable'],
            'nvr_port' => ['required', 'integer', 'between:1,65535'],
        ], ['nvr_user.required' => 'Isi user login NVR.', 'nvr_pass.required' => 'Isi password login NVR.']) + ['nvr_https' => $request->boolean('nvr_https')];
    }

    /** Simpan setelan baca NVR dari form perangkat lalu baca sekarang. Kembali [pesan sukses, pesan galat]. */
    public static function applyForm(Device $device, ?array $in, Collector $collector): array
    {
        if ($in === null) {
            return [null, null];
        }
        if ($in['nvr_login'] === 'new') {
            $name = 'Login ' . mb_substr($device->name, 0, 60);
            if (\App\Models\CameraProfile::where('name', $name)->exists()) {
                $name = mb_substr($name, 0, 70) . ' ' . $device->id;
            }
            $p = new \App\Models\CameraProfile(['name' => $name, 'username' => $in['nvr_user'], 'rtsp_port' => 554]);
            $p->password_enc = \Illuminate\Support\Facades\Crypt::encryptString($in['nvr_pass']);
            $p->save();
            Audit::log('created', "Profil login kamera \"{$name}\" dibuat untuk NVR {$device->name}");
            $profileId = $p->id;
        } else {
            $profileId = (int) $in['nvr_login'];
        }
        $src = NvrSource::firstOrNew(['device_id' => $device->id]);
        $src->fill(['device_id' => $device->id, 'profile_id' => $profileId, 'http_port' => $in['nvr_port'], 'https' => $in['nvr_https'], 'enabled' => true]);
        $src->save();
        try {
            $r = $collector->runNvr($device->id);
        } catch (\Throwable $e) {
            return [null, 'Kamera di NVR belum terbaca: collector tidak dapat dihubungi. Dicoba lagi otomatis dalam 5 menit.'];
        }

        return ($r['ok'] ?? false) ? [self::summary($device, $r), null]
            : [null, "Kamera di NVR {$device->name} gagal dibaca: " . ($r['error'] ?? 'tanpa keterangan')];
    }

    private static function summary(Device $device, array $r): string
    {
        $parts = ["{$r['channels']} kamera"];
        if ($r['offline'] ?? 0) {
            $parts[] = "{$r['offline']} terputus";
        }
        $msg = "Kamera di {$device->name} terbaca: " . implode(', ', $parts) . '.';
        if ($r['added'] ?? 0) {
            $msg .= " {$r['added']} perangkat kamera ditambahkan.";
        }
        if ($r['cctv'] ?? 0) {
            $msg .= " {$r['cctv']} masuk CCTV.";
        }

        return $msg;
    }

    private function read(Device $device, Collector $collector, string $prefix)
    {
        try {
            $r = $collector->runNvr($device->id);
        } catch (\Throwable $e) {
            return back()->with('error', $prefix . 'Collector tidak dapat dihubungi: ' . mb_substr($e->getMessage(), 0, 200));
        }
        if (! ($r['ok'] ?? false)) {
            return back()->with('error', $prefix . "NVR {$device->name} gagal dibaca: " . ($r['error'] ?? 'tanpa keterangan'));
        }

        return back()->with('ok', $prefix . self::summary($device, $r));
    }
}
