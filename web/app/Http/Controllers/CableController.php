<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\Cabling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Catatan kabel port ke port dan pelacakan jalur ujung ke ujung (lewat patch panel). */
class CableController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:64'], 'status' => ['nullable', Rule::in(array_keys(Cabling::STATUS))],
            'jenis' => ['nullable', Rule::in(array_keys(Cabling::TYPES))], 'perangkat' => ['nullable', 'integer']]);
        $q = DB::table('cables as c')
            ->leftJoin('devices as ad', 'ad.id', '=', 'c.a_device_id')->leftJoin('devices as bd', 'bd.id', '=', 'c.b_device_id')
            ->leftJoin('rack_items as ai', 'ai.id', '=', 'c.a_item_id')->leftJoin('rack_items as bi', 'bi.id', '=', 'c.b_item_id')
            ->select('c.*');
        if ($t = $f['q'] ?? null) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%';
            $q->where(fn ($w) => $w->where('c.label', 'ilike', $like)->orWhere('ad.name', 'ilike', $like)->orWhere('bd.name', 'ilike', $like)
                ->orWhere('ai.name', 'ilike', $like)->orWhere('bi.name', 'ilike', $like)->orWhere('c.note', 'ilike', $like));
        }
        if ($p = $f['perangkat'] ?? null) {
            $q->where(fn ($w) => $w->where('c.a_device_id', $p)->orWhere('c.b_device_id', $p));
        }
        $q->when($f['status'] ?? null, fn ($w, $s) => $w->where('c.status', $s))->when($f['jenis'] ?? null, fn ($w, $s) => $w->where('c.type', $s));
        $cables = $q->orderByRaw('c.label IS NULL, c.label')->orderBy('c.id')->paginate(100)->withQueryString();
        $edit = $request->filled('ubah') ? DB::table('cables')->find($request->integer('ubah')) : null;
        $all = collect($cables->items());
        if ($edit) {
            $all->push($edit);
        }

        return view('racks.cables', ['cables' => $cables, 'names' => Cabling::names($all), 'f' => $f, 'edit' => $edit,
            'prefill' => $request->only(['a', 'a_port']), 'opts' => Cabling::endOptions()]);
    }

    private function data(Request $r, ?int $id = null): array
    {
        $v = $r->validate([
            'a' => ['required', 'string'], 'a_port' => ['required', 'string', 'max:64'],
            'b' => ['required', 'string'], 'b_port' => ['required', 'string', 'max:64'],
            'label' => ['nullable', 'string', 'max:32'], 'type' => ['required', Rule::in(array_keys(Cabling::TYPES))],
            'color' => ['nullable', 'string', 'max:24'], 'length_m' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'status' => ['required', Rule::in(array_keys(Cabling::STATUS))], 'note' => ['nullable', 'string', 'max:255'],
        ], ['a_port.required' => 'Isi port ujung A.', 'b_port.required' => 'Isi port ujung B.']);
        $d = collect($v)->except(['a', 'b'])->all();
        foreach (['a', 'b'] as $side) {
            $e = Cabling::parseEnd($v[$side]);
            $ok = $e && DB::table($e[0] === 'd' ? 'devices' : 'rack_items')->where('id', $e[1])->exists();
            if (! $ok) {
                throw ValidationException::withMessages([$side => 'Pilih perangkat atau item rak.']);
            }
            $d["{$side}_device_id"] = $e[0] === 'd' ? $e[1] : null;
            $d["{$side}_item_id"] = $e[0] === 'i' ? $e[1] : null;
            $d["{$side}_port"] = trim($v["{$side}_port"]);
            if ($e[0] === 'i') {
                $item = DB::table('rack_items')->find($e[1]);
                if ($item->kind === 'patch' && $item->ports && (! ctype_digit($d["{$side}_port"]) || (int) $d["{$side}_port"] < 1 || (int) $d["{$side}_port"] > $item->ports)) {
                    throw ValidationException::withMessages(["{$side}_port" => "Port patch panel {$item->name} nomor 1 sampai {$item->ports}."]);
                }
            }
            if ($d['status'] !== 'retired') {
                $used = Cabling::at($e[0], $e[1], $d["{$side}_port"], $id)->count();
                $max = $e[0] === 'i' && ($item->kind ?? null) === 'patch' ? 2 : 1; // patch panel: depan dan belakang
                if ($used >= $max) {
                    throw ValidationException::withMessages(["{$side}_port" => $max === 2 ? 'Port patch panel ini sudah punya kabel depan dan belakang.' : 'Port ini sudah punya kabel. Cabut atau ubah kabel lama dulu.']);
                }
            }
        }
        if ($v['a'] === $v['b'] && strcasecmp($d['a_port'], $d['b_port']) === 0) {
            throw ValidationException::withMessages(['b_port' => 'Ujung A dan B tidak boleh port yang sama.']);
        }

        return $d;
    }

    public function store(Request $request)
    {
        $d = $this->data($request);
        $id = DB::table('cables')->insertGetId($d + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('created', 'Kabel ' . ($d['label'] ?: '#' . $id) . " {$d['a_port']} ke {$d['b_port']} dicatat");

        return redirect()->route('cables.index')->with('ok', 'Kabel ' . ($d['label'] ?: '#' . $id) . ' dicatat.');
    }

    public function update(Request $request, int $cable)
    {
        abort_unless(DB::table('cables')->where('id', $cable)->exists(), 404);
        $d = $this->data($request, $cable);
        DB::table('cables')->where('id', $cable)->update($d + ['updated_at' => now()]);
        Audit::log('updated', 'Kabel ' . ($d['label'] ?: '#' . $cable) . ' diubah');

        return redirect()->route('cables.index')->with('ok', 'Kabel disimpan.');
    }

    public function destroy(int $cable)
    {
        $c = DB::table('cables')->find($cable);
        abort_unless($c, 404);
        DB::table('cables')->where('id', $cable)->delete();
        Audit::log('deleted', 'Kabel ' . ($c->label ?: '#' . $cable) . ' dihapus');

        return back()->with('ok', 'Kabel dihapus.');
    }

    public function trace(int $cable)
    {
        $c = DB::table('cables')->find($cable);
        abort_unless($c, 404);
        $path = Cabling::trace($c);

        return view('racks.trace', ['c' => $c, 'path' => $path, 'names' => Cabling::names(collect($path)->pluck('cable'))]);
    }
}
