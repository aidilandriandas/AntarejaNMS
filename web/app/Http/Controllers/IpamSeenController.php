<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IPAM, Dari router: alamat yang dibaca langsung dari lease DHCP dan tabel ARP router (collector, paket ipmap),
 * lengkap dengan nama host dan komentar. Dari sini engineer bisa langsung memantau alamat yang belum terdaftar.
 */
class IpamSeenController extends Controller
{
    private function rows(array $f, array $presence = [])
    {
        $q = DB::table(DB::raw("(SELECT s.ip,
                (array_agg(s.mac ORDER BY s.last_seen DESC))[1] AS mac,
                (array_agg(COALESCE(NULLIF(s.comment, ''), s.hostname) ORDER BY COALESCE(NULLIF(s.comment, ''), s.hostname) IS NULL, s.kind = 'dhcp' DESC, s.last_seen DESC))[1] AS name,
                (array_agg(s.hostname ORDER BY s.hostname IS NULL, s.last_seen DESC))[1] AS hostname,
                bool_or(s.kind = 'dhcp') AS dhcp, bool_or(s.static) AS static, max(s.last_seen) AS last_seen,
                (array_agg(r.name ORDER BY s.kind = 'dhcp' DESC, s.last_seen DESC))[1] AS reporter,
                (array_agg(s.iface ORDER BY s.kind = 'dhcp' DESC, s.last_seen DESC))[1] AS iface,
                (array_agg(s.status ORDER BY s.kind = 'dhcp' DESC, s.last_seen DESC))[1] AS status
            FROM ip_seen s JOIN devices r ON r.id = s.reporter_id GROUP BY s.ip) AS x"))
            ->leftJoin('devices as d', 'd.host', '=', DB::raw('host(x.ip)'))
            ->leftJoin('ip_records as rec', 'rec.ip', '=', 'x.ip')
            ->select('x.*', DB::raw('host(x.ip) AS addr'), 'd.id as device_id', 'd.name as device_name', 'rec.name as rec_name', 'rec.source as rec_source');
        if ($t = trim((string) ($f['q'] ?? ''))) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $t) . '%';
            $q->where(fn ($w) => $w->whereRaw('host(x.ip) LIKE ?', [$like])->orWhere('x.mac', 'ilike', $like)->orWhere('x.name', 'ilike', $like)->orWhere('rec.name', 'ilike', $like));
        }
        if ($r = $f['router'] ?? null) {
            $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('ip_seen as s2')->whereColumn('s2.ip', 'x.ip')->where('s2.reporter_id', (int) $r));
        }
        match ($f['status'] ?? '') {
            'baru' => $q->whereNull('d.id'),
            'dipantau' => $q->whereNotNull('d.id'),
            'tanpa-nama' => $q->whereNull('x.name')->whereNull('rec.name'),
            default => null,
        };

        if ($k = $f['koneksi'] ?? null) {
            $ips = array_keys(array_filter($presence, fn ($p) => $k === 'nodhcp' ? $p->nodhcp : $p->state === $k));
            $q->whereIn(DB::raw('host(x.ip)'), $ips ?: ['0.0.0.0']);
        }

        return $q->orderBy('x.ip');
    }

    public function index(Request $request)
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'router' => ['nullable', 'integer'], 'status' => ['nullable', 'in:baru,dipantau,tanpa-nama'],
            'koneksi' => ['nullable', 'in:online,waiting,nodhcp,off']]);
        $presence = \App\Services\RouterPresence::map();
        $sources = Device::where('ipmap_enabled', true)->orderBy('name')
            ->get(['id', 'name', 'host', 'ipmap_kind', 'ipmap_at', 'ipmap_ok', 'ipmap_error', 'ipmap_count', 'ipmap_requested']);
        $base = $this->rows([]);
        $all = DB::query()->fromSub($base, 'y');

        return view('ipam.seen', [
            'rows' => $this->rows($f, $presence)->paginate(100)->withQueryString(),
            'presence' => $presence,
            'pcount' => collect($presence)->countBy('state')->put('nodhcp', collect($presence)->where('nodhcp', true)->count()),
            'f' => $f,
            'sources' => $sources,
            'stats' => [
                'total' => (clone $all)->count(),
                'new' => (clone $all)->whereNull('device_id')->count(),
                'named' => (clone $all)->where(fn ($w) => $w->whereNotNull('name')->orWhereNotNull('rec_name'))->count(),
            ],
            'categories' => Device::CATEGORIES,
        ]);
    }

    /** Minta collector membaca ulang semua router sumber sekarang. */
    public function refresh()
    {
        $n = Device::where('ipmap_enabled', true)->update(['ipmap_requested' => true]);

        return back()->with('status', $n ? "Pembacaan ulang {$n} router diminta. Hasil muncul dalam sekitar 1 menit." : 'Belum ada router sumber. Aktifkan di form perangkat bagian Mapping IP otomatis.');
    }

    /** Pantau alamat terpilih sebagai perangkat ping (tanpa SNMP). */
    public function monitor(Request $request)
    {
        $v = $request->validate([
            'ips' => ['required', 'array', 'min:1', 'max:200'],
            'ips.*' => ['ip'],
            'names' => ['nullable', 'array'],
            'names.*' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'in:' . implode(',', array_keys(Device::CATEGORIES))],
        ], ['ips.required' => 'Centang dulu alamat yang ingin dipantau.']);
        $added = 0;
        $skipped = 0;
        foreach (array_unique($v['ips']) as $ip) {
            if (Device::withoutGlobalScopes()->where('host', $ip)->exists()) {
                $skipped++;
                continue;
            }
            $name = trim((string) ($v['names'][$ip] ?? '')) ?: $ip;
            $d = Device::create(['name' => mb_substr($name, 0, 255), 'host' => $ip, 'category' => $v['category'] ?? 'other', 'enabled' => true,
                'ping_enabled' => true, 'snmp_enabled' => false, 'notes' => 'Ditambahkan dari IPAM, Dari router']);
            Audit::log('created', "Perangkat {$d->name} ({$d->host}) ditambahkan dari IPAM, Dari router (ping saja)", $d);
            $added++;
        }

        return back()->with('status', "{$added} alamat mulai dipantau dengan ping." . ($skipped ? " {$skipped} sudah terdaftar, dilewati." : '') . ' SNMP bisa diaktifkan nanti di form perangkat.');
    }
}
