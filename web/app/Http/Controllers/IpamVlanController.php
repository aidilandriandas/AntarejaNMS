<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * VLAN terdaftar: catatan resmi VLAN per grup (biasanya satu grup per site), dibandingkan dengan VLAN yang
 * benar-benar terbaca dari switch (device_vlans). Mirip daftar VLAN di aplikasi IPAM/DCIM umum.
 */
class IpamVlanController extends Controller
{
    public const STATUS = ['active' => 'Aktif', 'reserved' => 'Dicadangkan', 'deprecated' => 'Tidak dipakai lagi'];

    public function index(Request $request)
    {
        $f = $request->validate(['grup' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:64']]);
        $groups = DB::table('vlan_groups as g')->leftJoin('sites as s', 's.id', '=', 'g.site_id')->orderBy('g.name')
            ->get(['g.id', 'g.name', 'g.site_id', 'g.note', 's.code as site']);
        $vlans = DB::table('vlans as v')->leftJoin('vlan_groups as g', 'g.id', '=', 'v.group_id')
            ->when($f['grup'] ?? null, fn ($q, $g) => $q->where('v.group_id', $g))
            ->when($f['q'] ?? null, fn ($q, $t) => ctype_digit($t) ? $q->where('v.vid', (int) $t) : $q->where('v.name', 'ilike', '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%'))
            ->orderBy('v.vid')->orderBy('g.name')
            ->get(['v.*', 'g.name as grp', 'g.site_id']);

        // VLAN yang terbaca di switch, per nomor: daftar switch (dengan site) dan nama yang dipakai
        $seen = DB::table('device_vlans as dv')->join('devices as d', 'd.id', '=', 'dv.device_id')->where('d.enabled', true)
            ->get(['dv.vlan_id', 'dv.name', 'd.id', 'd.name as device', 'd.site_id'])->groupBy('vlan_id');
        $subnets = DB::table('subnets')->orderBy('cidr')->get(['id', DB::raw('cidr::text AS cidr'), 'vlan', 'vlan_id', 'site_id']);

        $vlans = $vlans->map(function ($v) use ($seen, $subnets) {
            $sw = collect($seen[$v->vid] ?? [])->filter(fn ($x) => ! $v->site_id || (int) $x->site_id === (int) $v->site_id)->values();
            $v->switches = $sw->unique('id')->values();
            $names = $sw->pluck('name')->filter()->unique()->values();
            $v->other_names = $names->reject(fn ($n) => strcasecmp(trim($n), trim($v->name)) === 0)->values();
            $v->subnets = $subnets->filter(fn ($s) => (int) $s->vlan_id === (int) $v->id
                || (! $s->vlan_id && (int) $s->vlan === (int) $v->vid && (! $v->site_id || ! $s->site_id || (int) $s->site_id === (int) $v->site_id)))->values();

            return $v;
        });

        // Terlihat di switch tapi belum terdaftar di grup mana pun yang cocok site-nya
        $registered = DB::table('vlans as v')->leftJoin('vlan_groups as g', 'g.id', '=', 'v.group_id')->get(['v.vid', 'g.site_id']);
        $unregistered = collect($seen)->map(function ($rows, $vid) use ($registered) {
            $left = collect($rows)->reject(fn ($x) => $registered->contains(fn ($r) => (int) $r->vid === (int) $vid && (! $r->site_id || (int) $r->site_id === (int) $x->site_id)));
            if ($left->isEmpty()) {
                return null;
            }

            return (object) ['vid' => (int) $vid, 'name' => $left->pluck('name')->filter()->countBy()->sortDesc()->keys()->first(), 'switches' => $left->unique('id')->values()];
        })->filter()->sortBy('vid')->values();

        $edit = $request->filled('ubah') ? $vlans->firstWhere('id', $request->integer('ubah')) ?? DB::table('vlans')->find($request->integer('ubah')) : null;

        return view('ipam.vlans', [
            'groups' => $groups, 'vlans' => $vlans, 'unregistered' => $unregistered, 'f' => $f, 'edit' => $edit,
            'sites' => Site::orderBy('code')->get(['id', 'code', 'name']),
            'roles' => collect(IpamController::ROLES)->merge($vlans->pluck('role')->filter())->unique()->sort()->values(),
        ]);
    }

    private function data(Request $r, ?int $id = null): array
    {
        $d = $r->validate([
            'vid' => ['required', 'integer', 'between:1,4094'], 'name' => ['required', 'string', 'max:64'],
            'group_id' => ['nullable', 'integer', 'exists:vlan_groups,id'], 'status' => ['nullable', Rule::in(array_keys(self::STATUS))],
            'role' => ['nullable', 'string', 'max:32'], 'note' => ['nullable', 'string', 'max:255'],
        ], ['vid.between' => 'Nomor VLAN 1 sampai 4094.']);
        $d['status'] = ($d['status'] ?? null) ?: 'active';
        $d['group_id'] = $d['group_id'] ?? null;
        $dup = DB::table('vlans')->where('vid', $d['vid'])->when($id, fn ($q) => $q->where('id', '<>', $id))
            ->where(fn ($q) => $d['group_id'] ? $q->where('group_id', $d['group_id']) : $q->whereNull('group_id'))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['vid' => "VLAN {$d['vid']} sudah terdaftar di grup ini."]);
        }

        return $d;
    }

    public function store(Request $request)
    {
        $d = $this->data($request);
        DB::table('vlans')->insert($d + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('created', "VLAN {$d['vid']} {$d['name']} didaftarkan");

        return redirect()->route('ipam.vlans', array_filter(['grup' => $d['group_id']]))->with('ok', "VLAN {$d['vid']} {$d['name']} didaftarkan.");
    }

    public function update(Request $request, int $vlan)
    {
        abort_unless(DB::table('vlans')->where('id', $vlan)->exists(), 404);
        $d = $this->data($request, $vlan);
        DB::table('vlans')->where('id', $vlan)->update($d + ['updated_at' => now()]);
        DB::table('subnets')->where('vlan_id', $vlan)->update(['vlan' => $d['vid'], 'vlan_name' => $d['name'], 'updated_at' => now()]);
        Audit::log('updated', "VLAN {$d['vid']} {$d['name']} diubah");

        return redirect()->route('ipam.vlans', array_filter(['grup' => $d['group_id']]))->with('ok', "VLAN {$d['vid']} disimpan.");
    }

    public function destroy(int $vlan)
    {
        $v = DB::table('vlans')->where('id', $vlan)->first();
        abort_unless($v, 404);
        DB::table('vlans')->where('id', $vlan)->delete();
        Audit::log('deleted', "VLAN {$v->vid} {$v->name} dihapus dari daftar");

        return back()->with('ok', "VLAN {$v->vid} dihapus dari daftar. Subnet yang memakainya tetap ada.");
    }

    public function storeGroup(Request $request)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:64', 'unique:vlan_groups,name'], 'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['name.unique' => 'Nama grup sudah dipakai.']);
        $id = DB::table('vlan_groups')->insertGetId($d + ['created_at' => now()]);
        Audit::log('created', "Grup VLAN {$d['name']} dibuat");

        return redirect()->route('ipam.vlans', ['grup' => $id])->with('ok', "Grup {$d['name']} dibuat.");
    }

    public function destroyGroup(int $group)
    {
        $g = DB::table('vlan_groups')->where('id', $group)->first();
        abort_unless($g, 404);
        $n = DB::table('vlans')->where('group_id', $group)->count();
        DB::table('vlan_groups')->where('id', $group)->delete();
        Audit::log('deleted', "Grup VLAN {$g->name} dihapus beserta {$n} VLAN");

        return redirect()->route('ipam.vlans')->with('ok', "Grup {$g->name} dihapus beserta {$n} VLAN di dalamnya.");
    }

    /** Daftarkan VLAN yang terbaca di switch tapi belum terdaftar, sekaligus. */
    public function import(Request $request)
    {
        $d = $request->validate(['vids' => ['required', 'array', 'max:500'], 'vids.*' => ['integer', 'between:1,4094'],
            'group_id' => ['nullable', 'integer', 'exists:vlan_groups,id']], ['vids.required' => 'Centang dulu VLAN yang ingin didaftarkan.']);
        $gid = $d['group_id'] ?? null;
        $site = $gid ? DB::table('vlan_groups')->where('id', $gid)->value('site_id') : null;
        $names = DB::table('device_vlans as dv')->join('devices as d', 'd.id', '=', 'dv.device_id')->whereIn('dv.vlan_id', $d['vids'])
            ->when($site, fn ($q) => $q->where('d.site_id', $site))->whereNotNull('dv.name')
            ->get(['dv.vlan_id', 'dv.name'])->groupBy('vlan_id')->map(fn ($r) => $r->pluck('name')->countBy()->sortDesc()->keys()->first());
        $added = 0;
        foreach (array_unique($d['vids']) as $vid) {
            $exists = DB::table('vlans')->where('vid', $vid)->where(fn ($q) => $gid ? $q->where('group_id', $gid) : $q->whereNull('group_id'))->exists();
            if (! $exists) {
                DB::table('vlans')->insert(['group_id' => $gid, 'vid' => $vid, 'name' => mb_substr($names[$vid] ?? 'VLAN' . $vid, 0, 64),
                    'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
                $added++;
            }
        }
        Audit::log('created', "{$added} VLAN didaftarkan dari switch");

        return redirect()->route('ipam.vlans', array_filter(['grup' => $gid]))->with('ok', "{$added} VLAN didaftarkan dari switch. Lengkapi peran dan catatannya bila perlu.");
    }
}
