<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Kabel port ke port. Ujung kabel = perangkat (dipantau) atau item rak (patch panel, PDU, dan lain-lain).
 * Patch panel meneruskan jalur: satu port punya kabel depan dan kabel belakang, jadi pelacakan berlanjut lewat port yang sama.
 */
class Cabling
{
    public const TYPES = ['cat5e' => 'UTP Cat5e', 'cat6' => 'UTP Cat6', 'cat6a' => 'UTP Cat6A', 'fo_sm' => 'Fiber single mode', 'fo_mm' => 'Fiber multi mode',
        'dac' => 'DAC / twinax', 'coax' => 'Koaksial', 'power' => 'Kabel daya', 'other' => 'Lainnya'];

    public const STATUS = ['connected' => 'Terpasang', 'planned' => 'Rencana', 'retired' => 'Dicabut'];

    public const ITEM_KINDS = ['patch' => 'Patch panel', 'pdu' => 'PDU', 'ups' => 'UPS', 'shelf' => 'Rak tray', 'cablemgmt' => 'Manajemen kabel', 'other' => 'Lainnya'];

    private const MAX_HOPS = 24;

    /** "d:12" / "i:5" menjadi ['d', 12]. */
    public static function parseEnd(?string $v): ?array
    {
        return preg_match('/^([di]):(\d+)$/', (string) $v, $m) ? [$m[1], (int) $m[2]] : null;
    }

    /** Kabel (yang belum dicabut) di satu ujung. */
    public static function at(string $t, int $id, string $port, ?int $except = null): Collection
    {
        $col = $t === 'd' ? 'device_id' : 'item_id';

        return DB::table('cables')->where('status', '<>', 'retired')->when($except, fn ($q) => $q->where('id', '<>', $except))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where("a_{$col}", $id)->whereRaw('lower(a_port) = lower(?)', [$port]))
                ->orWhere(fn ($w) => $w->where("b_{$col}", $id)->whereRaw('lower(b_port) = lower(?)', [$port])))
            ->get();
    }

    /** Ujung A dan B kabel sebagai [t, id, port]. */
    public static function ends(object $c): array
    {
        return [
            [$c->a_device_id ? 'd' : 'i', (int) ($c->a_device_id ?: $c->a_item_id), $c->a_port],
            [$c->b_device_id ? 'd' : 'i', (int) ($c->b_device_id ?: $c->b_item_id), $c->b_port],
        ];
    }

    private static function same(array $x, array $y): bool
    {
        return $x[0] === $y[0] && $x[1] === $y[1] && strcasecmp($x[2], $y[2]) === 0;
    }

    private static function isPatch(array $e): bool
    {
        return $e[0] === 'i' && DB::table('rack_items')->where('id', $e[1])->value('kind') === 'patch';
    }

    /** Kabel berikutnya bila ujung $e adalah port patch panel. */
    private static function next(array $e, int $from): ?object
    {
        return self::isPatch($e) ? self::at('i', $e[1], $e[2], $from)->first() : null;
    }

    /** Jalur lengkap yang melewati kabel ini: daftar segmen [dari, kabel, ke] dari ujung asal sampai ujung akhir. */
    public static function trace(object $cable): array
    {
        // mundur dari ujung A sampai ujung yang bukan patch panel
        [$a, $b] = self::ends($cable);
        $start = $a;
        $c = $cable;
        $seen = [$cable->id => true];
        for ($i = 0; $i < self::MAX_HOPS; $i++) {
            $prev = self::next($start, $c->id);
            if (! $prev || isset($seen[$prev->id])) {
                break;
            }
            $seen[$prev->id] = true;
            [$pa, $pb] = self::ends($prev);
            $start = self::same($pa, $start) ? $pb : $pa;
            $c = $prev;
        }
        // maju dari ujung asal
        $path = [];
        $here = $start;
        $seen = [];
        for ($i = 0; $i < self::MAX_HOPS && $c && ! isset($seen[$c->id]); $i++) {
            $seen[$c->id] = true;
            [$ca, $cb] = self::ends($c);
            $to = self::same($ca, $here) ? $cb : $ca;
            $path[] = ['from' => $here, 'cable' => $c, 'to' => $to];
            $here = $to;
            $c = self::next($to, $c->id);
        }

        return $path;
    }

    /** Nama tampilan untuk ujung-ujung yang dipakai (perangkat, item rak beserta raknya). */
    public static function names(iterable $cables): array
    {
        $dev = [];
        $item = [];
        foreach ($cables as $c) {
            foreach (self::ends($c) as [$t, $id]) {
                $t === 'd' ? $dev[$id] = true : $item[$id] = true;
            }
        }
        $out = [];
        foreach (DB::table('devices')->whereIn('id', array_keys($dev))->get(['id', 'name', 'status', 'rack_id']) as $d) {
            $out['d:' . $d->id] = (object) ['name' => $d->name, 'status' => $d->status, 'url' => route('devices.show', $d->id), 'rack' => $d->rack_id];
        }
        foreach (DB::table('rack_items as i')->join('racks as r', 'r.id', '=', 'i.rack_id')->whereIn('i.id', array_keys($item))->get(['i.id', 'i.name', 'i.kind', 'r.id as rack_id', 'r.name as rack']) as $i) {
            $out['i:' . $i->id] = (object) ['name' => $i->name, 'status' => null, 'url' => route('racks.show', $i->rack_id), 'rack' => $i->rack_id, 'kind' => $i->kind, 'rack_name' => $i->rack];
        }

        return $out;
    }

    /** Pilihan ujung untuk form: perangkat dan item rak. */
    public static function endOptions(): array
    {
        return [
            'devices' => DB::table('devices')->orderBy('name')->get(['id', 'name', 'host']),
            'items' => DB::table('rack_items as i')->join('racks as r', 'r.id', '=', 'i.rack_id')->leftJoin('sites as s', 's.id', '=', 'r.site_id')
                ->orderBy('r.name')->orderBy('i.u')->get(['i.id', 'i.name', 'i.kind', 'i.ports', 'r.name as rack', 's.code as site']),
        ];
    }
}
