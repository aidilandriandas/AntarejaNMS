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
        $parts = ["{$r['channels']} kamera"];
        if ($r['offline'] ?? 0) {
            $parts[] = "{$r['offline']} terputus";
        }
        $msg = $prefix . "NVR {$device->name} terbaca: " . implode(', ', $parts) . '.';
        if ($r['added'] ?? 0) {
            $msg .= " {$r['added']} perangkat kamera ditambahkan.";
        }
        if ($r['cctv'] ?? 0) {
            $msg .= " {$r['cctv']} masuk CCTV.";
        }

        return back()->with('ok', $msg);
    }
}
