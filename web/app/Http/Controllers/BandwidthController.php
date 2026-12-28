<?php

namespace App\Http\Controllers;

use App\Models\IspLink;
use App\Services\Audit;
use App\Services\Bandwidth;
use App\Services\Metrics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bandwidth: siapa yang memakai, queue yang sudah ada di router, saran pembatasan, dan skrip queue siap salin. */
class BandwidthController extends Controller
{
    public function index(Request $request, Metrics $metrics)
    {
        $subnets = collect(DB::select("SELECT id, cidr::text AS cidr, name, role, status FROM subnets WHERE status <> 'container' AND family(cidr) = 4 ORDER BY cidr"));
        $queues = DB::table('router_queues as q')->join('devices as d', 'd.id', '=', 'q.reporter_id')
            ->orderBy('d.name')->orderBy('q.pos')->get(['q.*', 'd.name as router']);
        $policies = DB::table('bw_policies as p')->leftJoin('devices as d', 'd.id', '=', 'p.router_id')->leftJoin('subnets as s', 's.id', '=', 'p.subnet_id')
            ->orderBy('p.name')->get(['p.*', 'd.name as router', DB::raw('s.cidr::text AS subnet')]);
        $usage = Bandwidth::usage();

        // nama dan subnet untuk IP pemakai terbesar
        $names = DB::table('ip_records')->whereIn(DB::raw('host(ip)'), $usage->pluck('ip'))->get([DB::raw('host(ip) AS ip'), 'name'])->pluck('name', 'ip')
            ->union(DB::table('devices')->whereIn('host', $usage->pluck('ip'))->pluck('name', 'host'));
        $limited = [];
        // Simple queue dibaca dari atas: queue pertama yang cocok yang menentukan. Queue tanpa max-limit (mis. bypass) tidak membatasi.
        foreach ($queues->where('disabled', false) as $q) {
            $lim = $q->max_down || $q->max_up;
            $limited[] = ['r' => Bandwidth::ranges($q->target), 'on' => (bool) $lim, 'label' => $q->router . ': ' . $q->name
                . ($lim ? ' (' . Bandwidth::rate((int) round($q->max_up / 1000)) . '/' . Bandwidth::rate((int) round($q->max_down / 1000)) . ')' : '')];
        }
        foreach ($policies as $p) {
            $limited[] = ['r' => Bandwidth::ranges($p->target), 'on' => false, 'plan' => true, 'label' => 'paket ' . $p->name . ', skrip belum tentu dipasang'];
        }
        $usage = $usage->map(function ($u) use ($names, $subnets, $limited) {
            $u->name = $names[$u->ip] ?? null;
            $n = ip2long($u->ip);
            $u->subnet = $subnets->filter(function ($s) use ($n) {
                [$lo, $hi] = Bandwidth::ranges($s->cidr)[0];

                return $n >= $lo && $n <= $hi;
            })->sortByDesc(fn ($s) => (int) explode('/', $s->cidr)[1])->first();
            $hit = collect($limited)->first(fn ($l) => Bandwidth::covers($l['r'], $u->ip));
            $u->limit = $hit && $hit['on'] ? $hit['label'] : null;
            $u->via = $hit && ! $hit['on'] ? $hit['label'] : null;

            return $u;
        });

        // link ISP: kapasitas dan puncak trafik masuk 24 jam
        $isps = IspLink::with('device:id,name')->orderBy('name')->get()->map(fn ($l) => [
            'id' => $l->id, 'name' => $l->name, 'mbps' => (float) $l->bandwidth_mbps,
            'peak' => $l->if_index === null ? null : $metrics->scalar(sprintf('max_over_time((rate(antareja_if_in_octets_total{device_id="%d",if_index="%d"}[5m]) * 8)[24h:5m])', $l->device_id, $l->if_index)),
            'now' => $l->if_index === null ? null : $metrics->scalar(sprintf('rate(antareja_if_in_octets_total{device_id="%d",if_index="%d"}[5m]) * 8', $l->device_id, $l->if_index)),
        ])->all();

        $routers = DB::table('devices')->where('ipmap_enabled', true)->where('ipmap_kind', 'mikrotik')->orderBy('name')->get(['id', 'name', 'host', 'ipmap_at', 'ipmap_ok']);
        $can = $request->user()->can('manage-devices');

        // form paket: ubah, atau isian awal dari saran
        $edit = $request->filled('ubah') ? $policies->firstWhere('id', $request->integer('ubah')) : null;
        $pre = null;
        if (! $edit && ($k = $request->query('preset')) && isset(Bandwidth::PRESETS[$k])) {
            [$label, $mode, $td, $tu, $ud, $uu] = Bandwidth::PRESETS[$k];
            $s = $subnets->firstWhere('id', $request->integer('subnet'));
            $pre = (object) ['name' => $label . ($s ? ' ' . $s->cidr : ''), 'mode' => $mode, 'total_down' => $td, 'total_up' => $tu, 'user_down' => $ud, 'user_up' => $uu,
                'subnet_id' => $s?->id, 'target' => $s?->cidr ?? '', 'router_id' => $routers->first()?->id, 'note' => null];
        } elseif (! $edit && ($t = $request->query('target')) && Bandwidth::ranges((string) $t)) {
            $pre = (object) ['name' => 'Batas ' . $t, 'mode' => 'shared', 'total_down' => 10000, 'total_up' => 5000, 'user_down' => 0, 'user_up' => 0,
                'subnet_id' => null, 'target' => (string) $t, 'router_id' => $routers->first()?->id, 'note' => null];
        }

        return view('bandwidth.index', [
            'isps' => $isps, 'usage' => $usage, 'queues' => $queues, 'policies' => $policies, 'routers' => $routers, 'subnets' => $subnets,
            'advice' => Bandwidth::advice($subnets, $queues, $policies, $usage, $isps, $routers->count(), $can),
            'total' => (float) $usage->sum('total'), 'edit' => $edit, 'pre' => $pre,
            'allRouters' => DB::table('devices')->whereIn('category', ['core', 'distribution', 'firewall'])->orWhere('ipmap_kind', 'mikrotik')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    private function data(Request $r, ?int $id = null): array
    {
        $v = $r->validate([
            'name' => ['required', 'string', 'max:64', Rule::unique('bw_policies', 'name')->ignore($id)],
            'router_id' => ['nullable', 'integer', 'exists:devices,id'], 'subnet_id' => ['nullable', 'integer', 'exists:subnets,id'],
            'target' => ['nullable', 'string', 'max:255'], 'mode' => ['required', Rule::in(array_keys(Bandwidth::MODES))],
            'total_down' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'total_up' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'user_down' => ['nullable', 'numeric', 'min:0', 'max:100000'], 'user_up' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['name.unique' => 'Nama paket sudah dipakai.']);
        $target = trim((string) ($v['target'] ?? ''));
        if ($target === '' && ! empty($v['subnet_id'])) {
            $target = DB::table('subnets')->where('id', $v['subnet_id'])->value(DB::raw('cidr::text'));
        }
        $parts = $target === '' ? [] : preg_split('/\s*,\s*/', $target);
        if (! $parts || count(Bandwidth::ranges($target)) !== count($parts)) {
            throw ValidationException::withMessages(['target' => 'Isi target berupa IP atau subnet, mis. 10.24.50.0/24 atau 10.24.5.31. Beberapa dipisah koma.']);
        }
        $kb = fn ($x) => (int) round(((float) ($x ?? 0)) * 1000); // isian dalam Mbps
        $d = ['name' => $v['name'], 'router_id' => $v['router_id'] ?? null, 'subnet_id' => $v['subnet_id'] ?? null, 'target' => implode(',', $parts),
            'mode' => $v['mode'], 'total_down' => $kb($v['total_down'] ?? 0), 'total_up' => $kb($v['total_up'] ?? 0),
            'user_down' => $v['mode'] === 'pcq' ? $kb($v['user_down'] ?? 0) : 0, 'user_up' => $v['mode'] === 'pcq' ? $kb($v['user_up'] ?? 0) : 0, 'note' => $v['note'] ?? null];
        if ($d['mode'] === 'shared' && ! $d['total_down'] && ! $d['total_up']) {
            throw ValidationException::withMessages(['total_down' => 'Batas bersama perlu angka turun atau naik.']);
        }

        return $d;
    }

    public function store(Request $request)
    {
        $d = $this->data($request);
        DB::table('bw_policies')->insert($d + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('created', "Paket bandwidth {$d['name']} untuk {$d['target']} dibuat (skrip, belum diterapkan ke router)");

        return redirect()->to(route('bandwidth.index') . '#skrip')->with('ok', "Paket {$d['name']} dibuat. Salin skripnya ke router bila sudah yakin.");
    }

    public function update(Request $request, int $policy)
    {
        abort_unless(DB::table('bw_policies')->where('id', $policy)->exists(), 404);
        $d = $this->data($request, $policy);
        DB::table('bw_policies')->where('id', $policy)->update($d + ['updated_at' => now()]);
        Audit::log('updated', "Paket bandwidth {$d['name']} diubah");

        return redirect()->to(route('bandwidth.index') . '#skrip')->with('ok', "Paket {$d['name']} disimpan.");
    }

    public function destroy(int $policy)
    {
        $p = DB::table('bw_policies')->find($policy);
        abort_unless($p, 404);
        DB::table('bw_policies')->where('id', $policy)->delete();
        Audit::log('deleted', "Paket bandwidth {$p->name} dihapus");

        return back()->with('ok', "Paket {$p->name} dihapus dari ANTAREJA. Queue yang sudah dipasang di router tidak ikut terhapus.");
    }

    /** Unduh skrip RouterOS untuk satu router (atau paket tanpa router bila id 0). */
    public function script(int $router)
    {
        $pol = DB::table('bw_policies')->when($router, fn ($q) => $q->where('router_id', $router), fn ($q) => $q->whereNull('router_id'))->orderBy('name')->get();
        abort_if($pol->isEmpty(), 404);
        $name = $router ? (DB::table('devices')->where('id', $router)->value('name') ?? 'router') : 'router';
        Audit::log('exported', "Skrip queue untuk {$name} diunduh");

        return response(Bandwidth::script($pol, $name), 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="queue-' . (preg_replace('/[^A-Za-z0-9]+/', '-', $name) ?: 'router') . '.rsc"',
        ]);
    }
}
