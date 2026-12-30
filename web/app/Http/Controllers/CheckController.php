<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\ServiceCheck;
use App\Services\Audit;
use App\Services\Collector;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Cek layanan HTTP(S), TCP, DNS. Lihat: semua peran; tambah/ubah/hapus/uji: engineer & admin. */
class CheckController extends Controller
{
    public function index(Request $request, \App\Services\CheckBeats $beats, \App\Services\Metrics $metrics)
    {
        $q = ServiceCheck::with('device.site')->orderByRaw("CASE WHEN NOT enabled THEN 4 WHEN status = 'down' THEN 0 WHEN status = 'slow' THEN 1 WHEN status = 'unknown' THEN 2 ELSE 3 END")->orderBy('name');
        if (in_array($s = $request->query('status'), ['up', 'slow', 'down', 'unknown'], true)) {
            $q->where('status', $s)->where('enabled', true);
        }
        if ($term = trim((string) $request->query('q'))) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
            $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('url', 'ilike', $like)
                ->orWhere('host', 'ilike', $like)->orWhereHas('device', fn ($d) => $d->where('name', 'ilike', $like)->orWhere('host', 'ilike', $like)));
        }
        $checks = $q->get();
        $sel = $checks->firstWhere('id', $request->integer('cek')) ?? $checks->first();
        $ids = $checks->pluck('id');

        $detail = null;
        if ($sel) {
            $one = collect([$sel]);
            $detail = [
                'beats' => $beats->beats($one, 90)[$sel->id] ?? [],
                'up24' => $beats->uptime($one->pluck('id'), '24h')[$sel->id] ?? null,
                'up30' => $beats->uptime($one->pluck('id'), '30d')[$sel->id] ?? null,
                'avg24' => $beats->avgMs($one->pluck('id'), '24h')[$sel->id] ?? null,
                'chart' => $metrics->range(['ms' => "avg_over_time(antareja_check_ms{check_id=\"{$sel->id}\"}[" . max(60, intdiv(86400, 360)) . 's])'], 86400),
                'events' => \App\Models\DeviceEvent::where('device_id', $sel->device_id)->whereIn('kind', ['check_down', 'check_up', 'check_slow'])
                    ->where('message', 'like', 'Cek ' . str_replace(['%', '_'], ['\%', '\_'], $sel->name) . ' (%')->orderByDesc('at')->limit(15)->get(),
            ];
        }

        return view('checks.index', [
            'checks' => $checks,
            'sel' => $sel,
            'detail' => $detail,
            'beats' => $beats->beats($checks->where('enabled', true), 30),
            'up24' => $beats->uptime($ids, '24h'),
            'counts' => ServiceCheck::where('enabled', true)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status'),
            'certSoon' => ServiceCheck::where('enabled', true)->whereNotNull('cert_expires_at')->where('cert_expires_at', '<', now()->addDays(30))->count(),
        ]);
    }

    public function create(Request $request)
    {
        return $this->form(new ServiceCheck(['type' => 'http', 'interval_s' => 60, 'timeout_s' => 10, 'severity' => 'high', 'verify_tls' => true,
            'enabled' => true, 'cert_warn_days' => 14, 'host' => Device::find($request->integer('device'))?->host]));
    }

    public function edit(ServiceCheck $check)
    {
        return $this->form($check);
    }

    private function form(ServiceCheck $c)
    {
        return view('checks.form', ['c' => $c]);
    }

    public function store(Request $request)
    {
        $c = new ServiceCheck($this->validated($request));
        $c->device_id = $this->deviceFor($c);
        $c->save();
        Audit::log('created', "Cek layanan {$c->name} ({$c->typeLabel()}) dibuat untuk {$c->target()}", $c);

        return redirect()->route('checks.index', ['cek' => $c->id])->with('ok', "Cek {$c->name} dibuat. Hasil pertama muncul dalam 15 detik, atau klik Uji sekarang.");
    }

    public function update(Request $request, ServiceCheck $check)
    {
        $check->fill($this->validated($request));
        $oldDevice = $check->getOriginal('device_id');
        if (! $check->template_check_id) {
            $check->device_id = $this->deviceFor($check);
        }
        $changes = Audit::diff($check);
        if ($check->isDirty(['type', 'host', 'url', 'port', 'query', 'device_id'])) {
            $check->forceFill(['status' => 'unknown', 'fail_streak' => 0, 'cert_expires_at' => null, 'last_at' => null]);
        }
        $check->save();
        Audit::log('updated', "Cek layanan {$check->name} diubah", $check, $changes);
        if ($oldDevice && $oldDevice !== $check->device_id) {
            $this->dropHelper((int) $oldDevice);
        }

        return redirect()->route('checks.index', ['cek' => $check->id])->with('ok', "Cek {$check->name} disimpan.");
    }

    public function destroy(ServiceCheck $check)
    {
        $check->delete();
        Audit::log('deleted', "Cek layanan {$check->name} dihapus", $check);
        $this->dropHelper((int) $check->device_id);

        return redirect()->route('checks.index')->with('ok', "Cek {$check->name} dihapus. Problem-nya ditutup pada penilaian berikutnya.");
    }

    public function run(ServiceCheck $check, Collector $collector)
    {
        try {
            $r = $collector->runCheck($check->id);
        } catch (\Throwable $e) {
            return back()->with('error', 'Collector tidak dapat dihubungi: ' . mb_substr($e->getMessage(), 0, 200));
        }
        $ms = round((float) ($r['ms'] ?? 0));

        return back()->with($r['ok'] ? 'ok' : 'error', $r['ok'] ? "Cek {$check->name} berhasil, {$ms} ms." : "Cek {$check->name} gagal: {$r['error']}");
    }

    /**
     * Perangkat untuk cek ini dicari dari alamat yang dicek. Bila alamat itu belum terdaftar, ANTAREJA menambahkannya
     * sebagai perangkat baru (ping saja, tanpa SNMP) supaya problem, maintenance, dan notifikasi cek tetap punya induk.
     */
    /** Hapus perangkat bantu yang dibuat otomatis untuk cek layanan bila tidak dipakai cek lain lagi. */
    private function dropHelper(int $id): void
    {
        $dev = Device::withoutGlobalScopes()->where('id', $id)->where('ping_target', true)->where('notes', 'Dibuat otomatis untuk cek layanan')->first();
        if ($dev && ! ServiceCheck::where('device_id', $id)->exists()) {
            Audit::log('deleted', "Perangkat bantu {$dev->host} dihapus karena tidak dipakai cek layanan lagi", $dev);
            $dev->delete();
        }
    }

    private function deviceFor(ServiceCheck $c): int
    {
        $host = $c->targetHost();
        $dev = Device::withoutGlobalScopes()->whereRaw('lower(host) = ?', [$host])->orderBy('id')->first();
        if (! $dev) {
            $dev = new Device(['name' => $host, 'host' => $host, 'category' => 'server', 'enabled' => true, 'ping_enabled' => true, 'snmp_enabled' => false,
                'ping_target' => true, 'notes' => 'Dibuat otomatis untuk cek layanan']);
            $dev->save();
            Audit::log('created', "Perangkat {$host} ditambahkan otomatis untuk cek layanan {$c->name}", $dev);
        }

        return $dev->id;
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:128'],
            'type' => ['required', Rule::in(array_keys(ServiceCheck::TYPES))],
            'url' => ['nullable', 'required_if:type,http', 'string', 'max:500', 'regex:#^https?://[^\s]+$#i'],
            'host' => ['nullable', 'required_if:type,tcp,dns', 'string', 'max:255', 'regex:/^[A-Za-z0-9._:-]+$/'],
            'port' => ['nullable', 'required_if:type,tcp', 'integer', 'between:1,65535'],
            'query' => ['nullable', 'required_if:type,dns', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'expect_status' => ['nullable', 'string', 'max:32', 'regex:/^\s*\d{3}(\s*-\s*\d{3})?(\s*,\s*\d{3}(\s*-\s*\d{3})?)*\s*$/'],
            'expect_text' => ['nullable', 'string', 'max:200'],
            'expect_answer' => ['nullable', 'ip'],
            'interval_s' => ['required', 'integer', Rule::in(array_keys(ServiceCheck::INTERVALS))],
            'timeout_s' => ['required', 'integer', 'between:1,60'],
            'slow_ms' => ['nullable', 'integer', 'between:1,600000'],
            'cert_warn_days' => ['nullable', 'integer', 'between:1,365'],
            'severity' => ['required', Rule::in(array_keys(\App\Models\Problem::SEVERITIES))],
        ], [
            'url.regex' => 'Isi alamat lengkap yang diawali http:// atau https://.',
            'url.required_if' => 'Isi alamat yang dicek.',
            'host.required_if' => 'Isi IP atau nama host server.',
            'host.regex' => 'Isi IP atau nama host saja, mis. 10.17.0.20 atau db.tambang.local.',
            'port.required_if' => 'Isi port TCP.',
            'query.required_if' => 'Isi nama yang ditanyakan ke server DNS.',
            'query.regex' => 'Isi nama domain saja, mis. fms.tambang.local.',
            'expect_status.regex' => 'Contoh: 200, atau 200-299, atau 200,301,302.',
        ]);
        $d['verify_tls'] = $r->boolean('verify_tls');
        $d['enabled'] = $r->boolean('enabled');
        // hanya kolom milik jenis cek ini yang disimpan
        $keep = ['http' => ['url', 'expect_status', 'expect_text', 'cert_warn_days'], 'tcp' => ['host', 'port'], 'dns' => ['host', 'query', 'expect_answer', 'port']][$d['type']];
        foreach (['host', 'url', 'port', 'query', 'expect_status', 'expect_text', 'expect_answer', 'cert_warn_days'] as $k) {
            if (! in_array($k, $keep, true)) {
                $d[$k] = null;
            }
        }
        if (isset($d['host'])) {
            $d['host'] = strtolower(trim($d['host']));
        }
        if ($d['type'] === 'http' && ! parse_url($d['url'], PHP_URL_HOST)) {
            throw ValidationException::withMessages(['url' => 'Alamat ini tidak punya nama host atau IP.']);
        }
        if ($d['type'] === 'dns' && empty($d['port'])) {
            $d['port'] = null;
        }
        if (($d['slow_ms'] ?? null) && $d['slow_ms'] >= $d['timeout_s'] * 1000) {
            throw ValidationException::withMessages(['slow_ms' => 'Ambang lambat harus di bawah batas waktu (' . $d['timeout_s'] * 1000 . ' ms).']);
        }

        return $d;
    }
}
