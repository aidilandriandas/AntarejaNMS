<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\UnifiController;
use App\Models\UnifiDevice;
use App\Services\Audit;
use App\Services\Collector;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Integrasi UniFi Controller: ANTAREJA membaca status perangkat UniFi dari controller (hanya baca),
 * jadi AP dan switch UniFi terpantau walau SNMP-nya mati. Kelola controller hanya untuk admin.
 */
class UnifiPageController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'kondisi' => ['nullable', 'in:putus,belum'],
            'jenis' => ['nullable', Rule::in(array_keys(UnifiDevice::TYPES))], 'controller' => ['nullable', 'integer']]);
        $controllers = UnifiController::orderBy('name')->get();
        $q = UnifiDevice::with('controller:id,name', 'device:id,name,status')
            ->when(isset($f['q']) ? addcslashes($f['q'], '%_\\') : null, fn ($q, $t) => $q->where(fn ($q) => $q->where('name', 'ilike', "%{$t}%")
                ->orWhere('model', 'ilike', "%{$t}%")->orWhere('ip', $t)->orWhere('mac', 'ilike', "%{$t}%")))
            ->when(($f['kondisi'] ?? null) === 'putus', fn ($q) => $q->whereIn('state', UnifiDevice::OFFLINE)->where('adopted', true)->where('disabled', false))
            ->when(($f['kondisi'] ?? null) === 'belum', fn ($q) => $q->whereNull('device_id'))
            ->when($f['jenis'] ?? null, fn ($q, $j) => $q->where('type', $j))
            ->when($f['controller'] ?? null, fn ($q, $c) => $q->where('controller_id', $c));
        // Yang terputus paling atas, lalu urut nama
        $devices = $q->orderByRaw('CASE WHEN state IN (' . implode(',', UnifiDevice::OFFLINE) . ') AND adopted AND NOT disabled THEN 0 ELSE 1 END')
            ->orderBy('name')->limit(1000)->get();
        $all = UnifiDevice::get(['state', 'adopted', 'disabled', 'clients', 'device_id', 'type']);

        return view('unifi.index', ['controllers' => $controllers, 'devices' => $devices, 'f' => $f,
            'types' => $all->pluck('type')->filter()->unique()->sort()->values(),
            'stats' => [
                'total' => $all->count(),
                'down' => $all->filter(fn ($d) => $d->adopted && ! $d->disabled && in_array((int) $d->state, UnifiDevice::OFFLINE, true))->count(),
                'clients' => (int) $all->sum('clients'),
                'unlinked' => $all->whereNull('device_id')->count(),
            ]]);
    }

    public function create()
    {
        return view('unifi.form', ['c' => new UnifiController(['site' => 'default', 'enabled' => true, 'auto_add' => true, 'verify_tls' => false]),
            'sites' => Site::orderBy('code')->get()]);
    }

    public function store(Request $request)
    {
        $c = new UnifiController($this->validated($request, true));
        $c->setPassword($request->input('password'));
        $c->save();
        Audit::log('created', "UniFi Controller {$c->name} ditambahkan ({$c->url})", $c);

        return redirect()->route('unifi.index')->with('ok', "Controller {$c->name} disimpan. Data perangkat muncul paling lama satu menit lagi, atau tekan Baca sekarang.");
    }

    public function edit(UnifiController $controller)
    {
        return view('unifi.form', ['c' => $controller, 'sites' => Site::orderBy('code')->get()]);
    }

    public function update(Request $request, UnifiController $controller)
    {
        $controller->fill($this->validated($request, false));
        $controller->setPassword($request->input('password'));
        $controller->save();
        Audit::log('updated', "UniFi Controller {$controller->name} diubah", $controller);

        return redirect()->route('unifi.index')->with('ok', "Controller {$controller->name} disimpan.");
    }

    public function destroy(UnifiController $controller)
    {
        $controller->delete();
        Audit::log('deleted', "UniFi Controller {$controller->name} dihapus. Perangkat yang sudah ditambahkan ke ANTAREJA tetap ada.", $controller);

        return redirect()->route('unifi.index')->with('ok', "Controller {$controller->name} dihapus.");
    }

    public function run(UnifiController $controller, Collector $collector)
    {
        try {
            $r = $collector->runUnifi($controller->id);
        } catch (\Throwable $e) {
            return back()->with('error', 'Collector tidak dapat dihubungi: ' . mb_substr($e->getMessage(), 0, 200));
        }
        if (! ($r['ok'] ?? false)) {
            return back()->with('error', "Controller {$controller->name} gagal dibaca: " . ($r['error'] ?? 'tanpa keterangan'));
        }
        $msg = "Controller {$controller->name} terbaca: {$r['devices']} perangkat, {$r['offline']} terputus";

        return back()->with('ok', $msg . (($r['added'] ?? 0) ? ", {$r['added']} ditambahkan ke ANTAREJA." : '.'));
    }

    private function validated(Request $r, bool $creating): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:255', 'regex:#^https?://[A-Za-z0-9.\-\[\]:]+(:\d{1,5})?/?$#'],
            'site' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'username' => ['required', 'string', 'max:128'],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'max:256'],
            'site_id' => ['nullable', 'integer', 'exists:sites,id'],
        ], [
            'url.regex' => 'Isi alamat dasar controller saja, mis. https://10.17.0.20:8443 (tanpa /manage atau path lain).',
            'site.regex' => 'Nama site di controller: huruf, angka, garis bawah. Bawaan "default".',
        ]);
        unset($d['password']);
        $d['url'] = rtrim($d['url'], '/');
        foreach (['verify_tls', 'enabled', 'auto_add'] as $b) {
            $d[$b] = $r->boolean($b);
        }

        return $d;
    }
}
