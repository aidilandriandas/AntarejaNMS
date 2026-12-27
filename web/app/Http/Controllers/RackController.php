<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Services\Audit;
use App\Services\Cabling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Rak per site: gambar unit (U) depan dan belakang, perangkat yang dipasang, dan item pasif seperti patch panel. */
class RackController extends Controller
{
    public function index(Request $request)
    {
        $racks = DB::table('racks as r')->leftJoin('sites as s', 's.id', '=', 'r.site_id')
            ->select('r.*', 's.code as site')
            ->selectRaw('(SELECT count(*) FROM devices d WHERE d.rack_id = r.id) AS devices')
            ->selectRaw('(SELECT count(*) FROM rack_items i WHERE i.rack_id = r.id) AS items')
            ->selectRaw("(SELECT COALESCE(sum(d.rack_height), 0) FROM devices d WHERE d.rack_id = r.id AND d.rack_u IS NOT NULL AND d.rack_face = 'front')
                + (SELECT COALESCE(sum(i.height), 0) FROM rack_items i WHERE i.rack_id = r.id AND i.u IS NOT NULL AND i.face = 'front') AS used_front")
            ->orderBy('s.code')->orderBy('r.name')->get();
        $edit = $request->filled('ubah') ? $racks->firstWhere('id', $request->integer('ubah')) : null;

        return view('racks.index', [
            'racks' => $racks, 'edit' => $edit, 'sites' => Site::orderBy('code')->get(['id', 'code', 'name']),
            'cables' => (int) DB::table('cables')->where('status', '<>', 'retired')->count(),
        ]);
    }

    public function show(int $rack)
    {
        $r = DB::table('racks as r')->leftJoin('sites as s', 's.id', '=', 'r.site_id')->where('r.id', $rack)->first(['r.*', 's.code as site', 's.name as site_name']);
        abort_unless($r, 404);
        $devices = DB::table('devices')->where('rack_id', $rack)->orderByDesc('rack_u')->get(['id', 'name', 'host', 'category', 'status', 'rack_u', 'rack_height', 'rack_face', 'hw_model']);
        $items = DB::table('rack_items')->where('rack_id', $rack)->orderByDesc('u')->get();
        $faces = ['front' => [], 'rear' => []];
        foreach ($devices as $d) {
            if ($d->rack_u) {
                $faces[$d->rack_face][$d->rack_u + $d->rack_height - 1] = (object) ['t' => 'd', 'id' => $d->id, 'name' => $d->name, 'h' => $d->rack_height, 'status' => $d->status,
                    'sub' => \App\Models\Device::CATEGORIES[$d->category] ?? $d->category, 'u' => $d->rack_u];
            }
        }
        foreach ($items as $i) {
            if ($i->u) {
                $faces[$i->face][$i->u + $i->height - 1] = (object) ['t' => 'i', 'id' => $i->id, 'name' => $i->name, 'h' => $i->height, 'status' => null,
                    'sub' => Cabling::ITEM_KINDS[$i->kind] . ($i->ports ? ', ' . $i->ports . ' port' : ''), 'u' => $i->u, 'kind' => $i->kind];
            }
        }
        // ambil kabel yang ujungnya ada di rak ini
        $cables = DB::table('cables')->where(fn ($q) => $q->whereIn('a_device_id', $devices->pluck('id'))->orWhereIn('b_device_id', $devices->pluck('id'))
            ->orWhereIn('a_item_id', $items->pluck('id'))->orWhereIn('b_item_id', $items->pluck('id')))->orderBy('label')->get();

        return view('racks.show', [
            'r' => $r, 'devices' => $devices, 'items' => $items, 'faces' => $faces, 'cables' => $cables, 'names' => Cabling::names($cables),
            'free' => DB::table('devices')->whereNull('rack_id')->when($r->site_id, fn ($q) => $q->where(fn ($w) => $w->where('site_id', $r->site_id)->orWhereNull('site_id')))
                ->orderBy('name')->get(['id', 'name', 'host']),
        ]);
    }

    private function data(Request $request, ?int $id = null): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:64'], 'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'location' => ['nullable', 'string', 'max:128'], 'u_height' => ['required', 'integer', 'between:1,60'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        $dup = DB::table('racks')->whereRaw('lower(name) = lower(?)', [$d['name']])->when($id, fn ($q) => $q->where('id', '<>', $id))
            ->where(fn ($q) => ! empty($d['site_id']) ? $q->where('site_id', $d['site_id']) : $q->whereNull('site_id'))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['name' => 'Nama rak sudah dipakai di site ini.']);
        }
        if ($id) {
            $top = max((int) DB::table('devices')->where('rack_id', $id)->max(DB::raw('rack_u + rack_height - 1')), (int) DB::table('rack_items')->where('rack_id', $id)->max(DB::raw('u + height - 1')));
            if ($top > $d['u_height']) {
                throw ValidationException::withMessages(['u_height' => "Ada isi rak sampai U{$top}. Turunkan isinya dulu."]);
            }
        }

        return $d;
    }

    public function store(Request $request)
    {
        $d = $this->data($request);
        $id = DB::table('racks')->insertGetId($d + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('created', "Rak {$d['name']} dibuat");

        return redirect()->route('racks.show', $id)->with('ok', "Rak {$d['name']} dibuat. Pasang perangkat dan patch panel di bawah.");
    }

    public function update(Request $request, int $rack)
    {
        abort_unless(DB::table('racks')->where('id', $rack)->exists(), 404);
        $d = $this->data($request, $rack);
        DB::table('racks')->where('id', $rack)->update($d + ['updated_at' => now()]);
        Audit::log('updated', "Rak {$d['name']} diubah");

        return redirect()->route('racks.show', $rack)->with('ok', 'Rak disimpan.');
    }

    public function destroy(int $rack)
    {
        $r = DB::table('racks')->where('id', $rack)->first();
        abort_unless($r, 404);
        DB::transaction(function () use ($rack) {
            DB::table('devices')->where('rack_id', $rack)->update(['rack_id' => null, 'rack_u' => null]);
            DB::table('racks')->where('id', $rack)->delete();
        });
        Audit::log('deleted', "Rak {$r->name} dihapus");

        return redirect()->route('racks.index')->with('ok', "Rak {$r->name} dihapus. Perangkatnya tetap ada, item pasif dan kabelnya ikut terhapus.");
    }

    /** Pastikan posisi muat dan tidak bertumpuk dengan isi rak lain di sisi yang sama. */
    private function checkSpace(object $rack, ?int $u, int $h, string $face, ?int $exceptDevice = null, ?int $exceptItem = null): void
    {
        if ($u === null) {
            return; // tersimpan di rak tanpa posisi (mis. di lantai rak)
        }
        if ($u < 1 || $u + $h - 1 > $rack->u_height) {
            throw ValidationException::withMessages(['u' => "Posisi U{$u} setinggi {$h}U tidak muat di rak {$rack->u_height}U."]);
        }
        $hi = $u + $h - 1;
        $clash = DB::table('devices')->where('rack_id', $rack->id)->where('rack_face', $face)->whereNotNull('rack_u')
            ->when($exceptDevice, fn ($q) => $q->where('id', '<>', $exceptDevice))
            ->whereRaw('rack_u <= ? AND rack_u + rack_height - 1 >= ?', [$hi, $u])->value('name')
            ?? DB::table('rack_items')->where('rack_id', $rack->id)->where('face', $face)->whereNotNull('u')
                ->when($exceptItem, fn ($q) => $q->where('id', '<>', $exceptItem))
                ->whereRaw('u <= ? AND u + height - 1 >= ?', [$hi, $u])->value('name');
        if ($clash) {
            throw ValidationException::withMessages(['u' => "U{$u} sampai U{$hi} sudah dipakai {$clash}."]);
        }
    }

    public function mount(Request $request, int $rack)
    {
        $r = DB::table('racks')->where('id', $rack)->first();
        abort_unless($r, 404);
        $d = $request->validate([
            'device_id' => ['required', 'integer', 'exists:devices,id'], 'u' => ['nullable', 'integer', 'min:1'],
            'height' => ['required', 'integer', 'between:1,20'], 'face' => ['required', Rule::in(['front', 'rear'])],
        ]);
        $this->checkSpace($r, $d['u'] ?? null, $d['height'], $d['face'], $d['device_id']);
        DB::table('devices')->where('id', $d['device_id'])->update(['rack_id' => $rack, 'rack_u' => $d['u'] ?? null, 'rack_height' => $d['height'], 'rack_face' => $d['face']]);
        $name = DB::table('devices')->where('id', $d['device_id'])->value('name');
        Audit::log('updated', "{$name} dipasang di rak {$r->name}" . (isset($d['u']) ? " U{$d['u']}" : ''));

        return back()->with('ok', "{$name} dipasang di rak {$r->name}.");
    }

    public function unmount(int $rack, int $device)
    {
        $name = DB::table('devices')->where('id', $device)->where('rack_id', $rack)->value('name');
        abort_unless($name, 404);
        DB::table('devices')->where('id', $device)->update(['rack_id' => null, 'rack_u' => null]);
        Audit::log('updated', "{$name} dilepas dari rak #{$rack}");

        return back()->with('ok', "{$name} dilepas dari rak.");
    }

    public function storeItem(Request $request, int $rack)
    {
        $r = DB::table('racks')->where('id', $rack)->first();
        abort_unless($r, 404);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:64'], 'kind' => ['required', Rule::in(array_keys(Cabling::ITEM_KINDS))],
            'u' => ['nullable', 'integer', 'min:1'], 'height' => ['required', 'integer', 'between:1,20'], 'face' => ['required', Rule::in(['front', 'rear'])],
            'ports' => ['nullable', 'integer', 'between:1,288'], 'note' => ['nullable', 'string', 'max:255'],
        ]);
        $this->checkSpace($r, $d['u'] ?? null, $d['height'], $d['face']);
        DB::table('rack_items')->insert($d + ['rack_id' => $rack, 'created_at' => now()]);
        Audit::log('created', "{$d['name']} ditambahkan ke rak {$r->name}");

        return back()->with('ok', "{$d['name']} ditambahkan.");
    }

    public function destroyItem(int $rack, int $item)
    {
        $i = DB::table('rack_items')->where('rack_id', $rack)->where('id', $item)->first();
        abort_unless($i, 404);
        $n = DB::table('cables')->where('a_item_id', $item)->orWhere('b_item_id', $item)->count();
        DB::table('rack_items')->where('id', $item)->delete();
        Audit::log('deleted', "{$i->name} dihapus dari rak #{$rack} beserta {$n} kabel");

        return back()->with('ok', "{$i->name} dihapus" . ($n ? " beserta {$n} kabelnya." : '.'));
    }
}
