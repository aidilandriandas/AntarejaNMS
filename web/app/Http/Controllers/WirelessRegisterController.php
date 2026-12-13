<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\Audit;
use App\Services\Collector;
use App\Services\TemplateSync;
use App\Support\Wireless;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Mendaftarkan radio lawan (station) yang terbaca di tabel AP tapi belum ada di ANTAREJA.
 * Perangkat baru: kategori Radio PTP / PTMP, site sama dengan AP, induknya AP (supaya peta dampak benar),
 * ping aktif. SNMP AP boleh ikut disalin (kredensial terenkripsi disalin apa adanya, tidak pernah didekripsi di sini).
 */
class WirelessRegisterController extends Controller
{
    public function store(Request $request, Collector $collector)
    {
        $d = $request->validate([
            'link' => ['required', 'string', 'max:120'],
            'copy_snmp' => ['nullable', 'boolean'],
            'back' => ['nullable', 'string', 'max:500'],
            'ap' => ['nullable', 'integer'],
        ]);

        // Hanya link yang tersambung, punya IP, belum terdaftar, dan terlihat oleh akun ini (Wireless::query memakai batas site)
        $q = Wireless::query()->where('w.connected', true)->whereNull('w.remote_device_id')
            ->whereNotNull('w.ip')->where('w.ip', '<>', '')->where('w.ip', '<>', '0.0.0.0');
        if ($d['link'] !== 'semua') {
            [$dev, $mac] = array_pad(explode('|', $d['link'], 2), 2, '');
            $q->where('w.device_id', (int) $dev)->where('w.mac', $mac);
        } elseif (! empty($d['ap'])) {
            $q->where('w.device_id', $d['ap']); // "semua" dari halaman satu AP
        }
        $links = $q->orderBy('d.name')->orderBy('w.name')->limit(200)->get(['w.device_id', 'w.mac', 'w.name', 'w.ip']);

        $back = $this->back($d['back'] ?? null);
        if ($links->isEmpty()) {
            return redirect($back)->with('error', 'Tidak ada radio lawan yang bisa ditambahkan. Lawan harus tersambung, belum terdaftar, dan IP-nya terbaca dari AP.');
        }

        $aps = Device::whereIn('id', $links->pluck('device_id')->unique())->get()->keyBy('id');
        $copy = (bool) ($d['copy_snmp'] ?? false);
        $made = $linked = [];
        $pollOk = true;
        foreach ($links->unique('ip') as $w) {
            // IP sudah dipakai perangkat lain (mis. belum sempat dicocokkan): sambungkan saja, jangan dobel
            if ($existing = Device::where('host', $w->ip)->first()) {
                $this->link($w->ip, $existing->id);
                $linked[] = $existing->name;

                continue;
            }
            $ap = $aps[$w->device_id];
            $dev = new Device;
            $dev->fill([
                'name' => mb_substr(trim((string) $w->name) !== '' ? trim($w->name) : "Radio {$w->ip}", 0, 128),
                'host' => $w->ip, 'site_id' => $ap->site_id, 'parent_id' => $ap->id, 'collector_id' => $ap->collector_id,
                'category' => 'ptp', 'enabled' => true, 'ping_enabled' => true, 'snmp_enabled' => false,
                'notes' => "Ditambahkan dari Link radio, tersambung ke {$ap->name}.",
            ]);
            if ($copy && $ap->snmp_enabled) {
                $dev->fill(['snmp_enabled' => true, 'snmp_version' => $ap->snmp_version, 'snmp_port' => $ap->snmp_port,
                    'snmp_v3_user' => $ap->snmp_v3_user, 'snmp_v3_level' => $ap->snmp_v3_level,
                    'snmp_v3_auth_proto' => $ap->snmp_v3_auth_proto, 'snmp_v3_priv_proto' => $ap->snmp_v3_priv_proto]);
                foreach (['snmp_community_enc', 'snmp_v3_auth_enc', 'snmp_v3_priv_enc'] as $k) {
                    $dev->{$k} = $ap->{$k};
                }
            }
            $dev->save();
            $this->link($w->ip, $dev->id);
            Audit::log('created', "Perangkat {$dev->name} ({$dev->host}) ditambahkan dari Link radio, induk {$ap->name}", $dev);
            TemplateSync::apply($dev);
            $pollOk = $pollOk && $collector->pollNow($dev->id);
            $made[] = $dev->name;
        }

        $msg = collect([
            $made ? count($made) . ' radio ditambahkan: ' . implode(', ', array_slice($made, 0, 8)) . (count($made) > 8 ? ', dan lainnya' : '') . '.' : null,
            $linked ? count($linked) . ' sudah terdaftar dan langsung disambungkan: ' . implode(', ', array_slice($linked, 0, 8)) . '.' : null,
            $made ? ($copy ? 'SNMP disalin dari AP.' : 'SNMP belum diisi, atur di halaman perangkat bila perlu.') . ' Status muncul setelah putaran ping berikutnya.' : null,
        ])->filter()->implode(' ');

        return redirect($back)->with('ok', $msg);
    }

    /** Isi remote_device_id semua link yang IP lawannya cocok, tanpa menunggu putaran SNMP berikutnya. */
    private function link(string $ip, int $deviceId): void
    {
        DB::table('wireless_links')->where('ip', $ip)->whereNull('remote_device_id')->where('device_id', '<>', $deviceId)
            ->update(['remote_device_id' => $deviceId]);
    }

    /** Kembali ke halaman asal (Link radio atau halaman perangkat AP), hanya URL di aplikasi ini. */
    private function back(?string $url): string
    {
        $base = rtrim(url('/'), '/');

        return $url && (str_starts_with($url, $base . '/') || $url === $base) ? $url : route('wireless.index');
    }
}
