<?php

namespace App\Http\Controllers;

use App\Models\Problem;
use App\Models\Site;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * IPAM: subnet per VLAN (manual atau impor Excel) dengan range peruntukan, pemakaian IP dari tabel ARP router,
 * pencarian IP/MAC, IP kosong, dan konflik IP. Hanya membaca data yang dikumpulkan collector.
 */
class IpamController extends Controller
{
    /** Status subnet ala NetBox: container hanya wadah subnet anak, tidak dipakai langsung. */
    public const STATUS = ['active' => 'Aktif', 'container' => 'Container', 'reserved' => 'Dicadangkan', 'deprecated' => 'Tidak dipakai lagi'];

    /** Status catatan IP. */
    public const IP_STATUS = ['active' => 'Aktif', 'reserved' => 'Dicadangkan', 'dhcp' => 'DHCP', 'deprecated' => 'Tidak dipakai lagi'];

    /** Saran peran subnet (bebas diisi lain). */
    public const ROLES = ['Manajemen', 'Server', 'CCTV', 'WiFi karyawan', 'WiFi tamu', 'Office', 'Radio backhaul', 'VoIP', 'IoT / sensor', 'Point to point', 'Publik'];

    /** Susun subnet menjadi pohon (induk = subnet terkecil yang memuatnya): tambah depth, parent_id, children, dan cakupan anak. */
    public static function tree(array $subnets): array
    {
        foreach ($subnets as $x) {
            [$net, $bits] = explode('/', $x->cidr);
            $x->lo = ip2long($net);
            $x->bits = (int) $bits;
            $x->hi = $x->lo + 2 ** (32 - $x->bits) - 1;
            $x->children = 0;
            $x->child_cover = 0;
        }
        usort($subnets, fn ($a, $b) => [$a->lo, $a->bits] <=> [$b->lo, $b->bits]);
        $stack = [];
        foreach ($subnets as $x) {
            while ($stack && ! ($x->lo >= end($stack)->lo && $x->hi <= end($stack)->hi && $x->bits > end($stack)->bits)) {
                array_pop($stack);
            }
            $parent = $stack ? end($stack) : null;
            $x->depth = count($stack);
            $x->parent_id = $parent?->id;
            if ($parent) {
                $parent->children++;
                $parent->child_cover += $x->hi - $x->lo + 1;
            }
            $stack[] = $x;
        }

        return $subnets;
    }

    /** Blok kosong berukuran /$bits di dalam subnet induk, tidak bertabrakan dengan subnet yang sudah ada. */
    public static function freeBlocks(string $cidr, int $bits, int $limit = 8): array
    {
        [$net, $pb] = explode('/', $cidr);
        $lo = ip2long($net);
        $hi = $lo + 2 ** (32 - (int) $pb) - 1;
        $taken = collect(DB::select('SELECT cidr::text AS c FROM subnets WHERE cidr << ?::cidr', [$cidr]))->map(function ($r) {
            [$n, $b] = explode('/', $r->c);

            return [ip2long($n), ip2long($n) + 2 ** (32 - (int) $b) - 1];
        })->sortBy(0)->values()->all();
        $step = 2 ** (32 - $bits);
        $out = [];
        for ($a = $lo, $i = 0; $a + $step - 1 <= $hi && count($out) < $limit && $i < 65536; $i++) {
            $b = $a + $step - 1;
            $clash = null;
            foreach ($taken as [$tl, $th]) {
                if ($tl <= $b && $th >= $a) {
                    $clash = $th;
                    break;
                }
            }
            if ($clash === null) {
                $out[] = long2ip($a) . '/' . $bits;
                $a += $step;
            } else {
                $a = (intdiv($clash - $lo, $step) + 1) * $step + $lo; // lompat ke blok sejajar setelah subnet yang bentrok
            }
        }

        return $out;
    }

    /** IP kosong pertama dari $from sampai $to: tidak tercatat, tidak di ARP, bukan IP interface atau perangkat, bukan gateway. */
    public static function firstFree(string $from, string $to, ?string $gateway): ?string
    {
        $n = ip2long($to) - ip2long($from);
        if ($n < 0) {
            return null;
        }
        $r = DB::selectOne(<<<'SQL'
            SELECT host(c.ip) AS ip FROM (SELECT (?::inet + g) AS ip FROM generate_series(0::bigint, ?::bigint) g) c
            WHERE NOT EXISTS (SELECT 1 FROM ip_records r WHERE r.ip = c.ip)
              AND NOT EXISTS (SELECT 1 FROM arp_entries a WHERE a.ip = c.ip)
              AND NOT EXISTS (SELECT 1 FROM device_ips di WHERE di.ip = c.ip)
              AND NOT EXISTS (SELECT 1 FROM devices d WHERE d.host = host(c.ip))
              AND (?::inet IS NULL OR c.ip <> ?::inet)
            ORDER BY c.ip LIMIT 1
        SQL, [$from, min($n, 65535), $gateway, $gateway]);

        return $r?->ip;
    }

    public function index(Request $request)
    {
        $subnets = DB::select(<<<'SQL'
            SELECT s.id, s.cidr::text AS cidr, s.name, s.vlan, s.vlan_name, s.iface, host(s.gateway) AS gateway, s.note, s.source, s.status, s.role, s.site_id, st.code AS site,
                CASE WHEN masklen(s.cidr) >= 31 THEN 2 ^ (32 - masklen(s.cidr)) ELSE 2 ^ (32 - masklen(s.cidr)) - 2 END AS size,
                (SELECT count(*) FROM (
                    SELECT ip FROM arp_entries a WHERE a.ip << s.cidr AND a.last_seen > now() - interval '7 days'
                    UNION SELECT ip FROM device_ips di WHERE di.ip << s.cidr
                    UNION SELECT ip FROM ip_records r WHERE r.ip << s.cidr) u) AS used,
                (SELECT count(*) FROM ip_records r WHERE r.ip << s.cidr) AS recorded,
                (SELECT string_agg(r.purpose, ', ' ORDER BY r.start_ip) FROM ip_ranges r WHERE r.subnet_id = s.id) AS purposes
            FROM subnets s LEFT JOIN sites st ON st.id = s.site_id
            WHERE family(s.cidr) = 4
            ORDER BY s.cidr
        SQL);

        $subnets = self::tree($subnets);
        $f = $request->validate(['status' => ['nullable', Rule::in(array_keys(self::STATUS))], 'peran' => ['nullable', 'string', 'max:32'], 'site' => ['nullable', 'integer']]);
        $all = $subnets;
        if (array_filter($f)) {
            $subnets = array_values(array_filter($subnets, fn ($x) => (empty($f['status']) || $x->status === $f['status'])
                && (empty($f['peran']) || $x->role === $f['peran']) && (empty($f['site']) || (int) $x->site_id === (int) $f['site'])));
        }

        return view('ipam.index', [
            'fromRouter' => self::routerNetworks(),
            'subnets' => $subnets,
            'all' => $all,
            'f' => $f,
            'roles' => collect(self::ROLES)->merge(collect($all)->pluck('role')->filter())->unique()->sort()->values(),
            'vlans' => self::vlanOptions(),
            'sites' => Site::orderBy('code')->get(),
            'conflicts' => Problem::open()->where('kind', 'ip_conflict')->with('device')->orderByDesc('started_at')->get(),
            'changes' => DB::table('arp_changes as c')->join('devices as d', 'd.id', '=', 'c.reporter_id')->where('c.at', '>', now()->subDay())
                ->orderByDesc('c.at')->limit(30)->get(['c.at', DB::raw('host(c.ip) as ip'), 'c.old_mac', 'c.new_mac', 'd.name as reporter']),
            'moves' => DB::select(<<<'SQL'
                SELECT m.at, m.mac, fd.name AS from_name, fi.name AS from_port, td.name AS to_name, m.to_device_id, m.to_if_index, ti.name AS to_port,
                    (SELECT host(a.ip) FROM arp_entries a WHERE a.mac = m.mac ORDER BY a.last_seen DESC LIMIT 1) AS ip
                FROM mac_moves m LEFT JOIN devices fd ON fd.id = m.from_device_id LEFT JOIN devices td ON td.id = m.to_device_id
                LEFT JOIN interfaces fi ON fi.device_id = m.from_device_id AND fi.if_index = m.from_if_index
                LEFT JOIN interfaces ti ON ti.device_id = m.to_device_id AND ti.if_index = m.to_if_index
                WHERE m.at > now() - interval '7 days' ORDER BY m.at DESC LIMIT 30
            SQL),
            'tracked' => (int) DB::table('mac_locations')->where('last_seen', '>', now()->subDay())->count(),
            'stats' => DB::selectOne("SELECT (SELECT count(DISTINCT ip) FROM arp_entries WHERE last_seen > now() - interval '7 days') AS ips,
                (SELECT count(DISTINCT mac) FROM arp_entries WHERE last_seen > now() - interval '7 days') AS macs,
                (SELECT count(DISTINCT reporter_id) FROM arp_entries) AS routers"),
        ]);
    }

    /** Subnet yang terpasang di interface router (dibaca Mapping IP otomatis) tapi belum dicatat di IPAM. */
    public static function routerNetworks()
    {
        return collect(DB::select(<<<'SQL'
            SELECT DISTINCT ON (rn.cidr) rn.cidr::text AS cidr, host(rn.gateway) AS gateway, rn.iface, rn.vlan, rn.comment, rn.dynamic, rn.disabled,
                d.name AS router, d.site_id,
                (SELECT count(DISTINCT a.ip) FROM arp_entries a WHERE a.ip << rn.cidr AND a.last_seen > now() - interval '7 days') AS seen
            FROM router_networks rn JOIN devices d ON d.id = rn.reporter_id
            WHERE family(rn.cidr) = 4 AND NOT EXISTS (SELECT 1 FROM subnets s WHERE s.cidr = rn.cidr)
            ORDER BY rn.cidr, rn.dynamic, rn.disabled
        SQL));
    }

    /** Catat subnet dari router yang dicentang. */
    public function importRouter(Request $request)
    {
        $d = $request->validate(['cidrs' => ['required', 'array', 'max:500'], 'cidrs.*' => ['string', 'max:43']], ['cidrs.required' => 'Centang minimal satu subnet.']);
        $rows = self::routerNetworks()->keyBy('cidr')->only($d['cidrs']);
        $vlanIds = DB::table('vlans')->get(['id', 'vid', 'name'])->groupBy('vid');
        $n = 0;
        foreach ($rows as $r) {
            $v = $r->vlan ? $vlanIds->get($r->vlan) : null;
            $one = $v && $v->count() === 1 ? $v->first() : null;
            $n += DB::table('subnets')->insertOrIgnore([
                'cidr' => $r->cidr, 'name' => mb_substr($r->comment ?: ($r->iface ?: $r->cidr), 0, 128), 'gateway' => $r->gateway,
                'vlan' => $r->vlan, 'vlan_name' => $one?->name, 'vlan_id' => $one?->id, 'iface' => $r->iface ? mb_substr($r->iface, 0, 32) : null,
                'site_id' => $r->site_id, 'status' => 'active', 'source' => 'auto', 'note' => "Dari router {$r->router}",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Audit::log('created', "{$n} subnet dicatat dari router");

        return redirect()->route('ipam.index')->with('ok', "{$n} subnet dicatat dari router.");
    }

    /** VLAN terdaftar untuk pilihan di form subnet. */
    public static function vlanOptions()
    {
        return DB::table('vlans as v')->leftJoin('vlan_groups as g', 'g.id', '=', 'v.group_id')->orderBy('g.name')->orderBy('v.vid')
            ->get(['v.id', 'v.vid', 'v.name', 'g.name as grp']);
    }

    public function show(Request $request, int $subnet)
    {
        $s = DB::selectOne('SELECT s.*, s.cidr::text AS cidr_text, host(s.gateway) AS gateway_text, masklen(s.cidr) AS bits, host(network(s.cidr)) AS net, st.code AS site
            FROM subnets s LEFT JOIN sites st ON st.id = s.site_id WHERE s.id = ?', [$subnet]);
        abort_unless($s, 404);
        $parents = DB::select('SELECT id, cidr::text AS cidr, name FROM subnets WHERE cidr >> ?::cidr ORDER BY masklen(cidr)', [$s->cidr_text]);
        $kids = collect(self::tree(DB::select(<<<'SQL'
            SELECT s.id, s.cidr::text AS cidr, s.name, s.status, s.role, s.vlan,
                CASE WHEN masklen(s.cidr) >= 31 THEN 2 ^ (32 - masklen(s.cidr)) ELSE 2 ^ (32 - masklen(s.cidr)) - 2 END AS size,
                (SELECT count(*) FROM (SELECT ip FROM arp_entries a WHERE a.ip << s.cidr AND a.last_seen > now() - interval '7 days'
                    UNION SELECT ip FROM device_ips di WHERE di.ip << s.cidr UNION SELECT ip FROM ip_records r WHERE r.ip << s.cidr) u) AS used
            FROM subnets s WHERE s.cidr << ?::cidr
        SQL, [$s->cidr_text])))->where('parent_id', null)->values(); // anak langsung (depth 0 di dalam induk ini)
        $cover = $kids->sum(fn ($k) => $k->hi - $k->lo + 1);
        $want = $request->integer('ukuran') ?: null;
        $blocks = $want && $want > $s->bits && $want <= 30 ? self::freeBlocks($s->cidr_text, $want) : [];
        $vlan = $s->vlan_id ? DB::table('vlans as v')->leftJoin('vlan_groups as g', 'g.id', '=', 'v.group_id')->where('v.id', $s->vlan_id)->first(['v.vid', 'v.name', 'g.name as grp']) : null;
        $bits = (int) $s->bits;
        $big = $bits < 22 || $s->status === 'container'; // > 1024 alamat atau container: tampilkan daftar terpakai saja
        $rows = DB::select(<<<'SQL'
            SELECT host(x.ip) AS ip, x.kind, x.mac, x.last_seen, x.reporter, x.device_id, x.device_name
            FROM (
                SELECT a.ip, 'arp' AS kind, a.mac, a.last_seen, r.name AS reporter, NULL::bigint AS device_id, NULL AS device_name
                FROM arp_entries a JOIN devices r ON r.id = a.reporter_id WHERE a.ip << ?::cidr
                UNION ALL
                SELECT s.ip, 'seen', lower(s.mac), CASE WHEN s.kind = 'arp' OR s.status = 'bound' THEN s.last_seen END, r.name, NULL::bigint, NULL
                FROM ip_seen s JOIN devices r ON r.id = s.reporter_id WHERE s.ip << ?::cidr                UNION ALL
                SELECT di.ip, 'iface', NULL, di.updated_at, NULL, d.id, d.name FROM device_ips di JOIN devices d ON d.id = di.device_id WHERE di.ip << ?::cidr
                UNION ALL
                SELECT d.host::inet, 'device', NULL, d.last_ping_at, NULL, d.id, d.name FROM devices d
                WHERE d.host ~ '^\d{1,3}(\.\d{1,3}){3}$' AND d.host::inet << ?::cidr
            ) x ORDER BY x.ip, x.last_seen DESC NULLS LAST
        SQL, [$s->cidr_text, $s->cidr_text, $s->cidr_text, $s->cidr_text]);
        $presence = \App\Services\RouterPresence::map($s->cidr_text);
        $records = DB::table('ip_records')->whereRaw('ip << ?::cidr', [$s->cidr_text])->get()->keyBy(fn ($r) => (string) $r->ip);

        // Gabung per IP: perangkat terdaftar > IP interface > ARP terbaru
        $ips = [];
        foreach ($rows as $r) {
            $e = $ips[$r->ip] ?? ['ip' => $r->ip, 'device_id' => null, 'device' => null, 'macs' => [], 'last_seen' => null, 'reporter' => null, 'iface' => false];
            if ($r->kind === 'seen') {
                if ($r->mac) {
                    $e['macs'][$r->mac] = true;
                }
                $e['reporter'] ??= $r->reporter;
            } elseif ($r->kind !== 'arp') {
                $e['device_id'] ??= $r->device_id;
                $e['device'] ??= $r->device_name;
                $e['iface'] = $e['iface'] || $r->kind === 'iface';
            } else {
                $e['macs'][strtolower((string) $r->mac)] = true;
                $e['reporter'] ??= $r->reporter;
            }
            if ($r->last_seen && (! $e['last_seen'] || $r->last_seen > $e['last_seen'])) {
                $e['last_seen'] = $r->last_seen;
            }
            $ips[$r->ip] = $e;
        }
        foreach ($records as $ip => $r) {
            $ips[$ip] ??= ['ip' => $ip, 'device_id' => null, 'device' => null, 'macs' => [], 'last_seen' => null, 'reporter' => null, 'iface' => false];
        }
        $week = now()->subDays(7);
        foreach ($ips as $ip => &$e) {
            $e['macs'] = array_keys($e['macs']);
            $e['record'] = $records[$ip] ?? null;
            $e['presence'] = $presence[$ip] ?? null;
            $fresh = $e['last_seen'] && \Illuminate\Support\Carbon::parse($e['last_seen'])->gt($week);
            $e['state'] = $e['device'] ? 'device' : ($fresh ? 'used' : ($e['record'] ? 'recorded' : 'stale'));
        }
        unset($e);
        uksort($ips, fn ($a, $b) => ip2long($a) <=> ip2long($b));

        // Range peruntukan: jumlah terpakai dan IP kosong berikutnya
        $ranges = DB::table('ip_ranges')->where('subnet_id', $s->id)->orderBy('start_ip')->get()->values()->map(function ($r, $i) use ($ips, $s) {
            $lo = ip2long($r->start_ip);
            $hi = ip2long($r->end_ip);
            $used = 0;
            foreach ($ips as $ip => $e) {
                $n = ip2long($ip);
                if ($n >= $lo && $n <= $hi) {
                    $used++;
                }
            }
            $next = null;
            for ($n = $lo; $n <= $hi && $n - $lo < 65536; $n++) {
                $ip = long2ip($n);
                if (! isset($ips[$ip]) && $ip !== $s->gateway_text) {
                    $next = $ip;
                    break;
                }
            }
            $r->lo = $lo;
            $r->hi = $hi;
            $r->size = $hi - $lo + 1;
            $r->used = $used;
            $r->next = $next;
            $r->tone = 'r' . ($i % 6);

            return $r;
        });

        $devStatus = DB::table('devices')->whereIn('id', collect($ips)->pluck('device_id')->filter()->all())->pluck('status', 'id');
        foreach ($ips as &$e) {
            $p = $e['presence'];
            $up = $e['device_id'] && ($devStatus[$e['device_id']] ?? null) === 'up';
            $down = $e['device_id'] && ($devStatus[$e['device_id']] ?? null) === 'down';
            // Warna peta mengikuti koneksi saat ini, bukan sekadar pernah terlihat
            $e['map'] = match (true) {
                $p && $p->state === 'online' && $p->nodhcp => 'nodhcp',
                ($p && $p->state === 'online') || $up => 'online',
                $down => 'down',
                $p && $p->state === 'waiting' => 'waiting',
                $e['state'] === 'used' => 'stale',
                $e['state'] === 'device' => 'waiting',
                $e['record'] !== null => 'recorded',
                default => 'stale',
            };
            $e['monitored'] = (bool) $e['device_id'];
        }
        unset($e);
        $grid = [];
        $free = [];
        if (! $big) {
            $start = ip2long($s->net);
            $count = 2 ** (32 - $bits);
            for ($i = 0; $i < $count; $i++) {
                $ip = long2ip($start + $i);
                $edge = $bits <= 30 && ($i === 0 || $i === $count - 1);
                $state = $edge ? 'reserved' : ($ips[$ip]['map'] ?? ($ip === $s->gateway_text ? 'gateway' : 'free'));
                $n = $start + $i;
                $rg = $ranges->first(fn ($r) => $n >= $r->lo && $n <= $r->hi);
                $grid[] = ['ip' => $ip, 'state' => $state, 'info' => $ips[$ip] ?? null, 'range' => $rg, 'gw' => $ip === $s->gateway_text];
                if ($state === 'free' && count($free) < 20) {
                    $free[] = $ip;
                }
            }
        }
        $conflictIps = Problem::open()->where('kind', 'ip_conflict')->pluck('sensor_key')->map(fn ($k) => substr($k, 3))->flip();

        return view('ipam.show', ['parents' => $parents, 'kids' => $kids, 'cover' => $cover, 'want' => $want, 'blocks' => $blocks, 'vlan' => $vlan,
            'vlans' => self::vlanOptions(), 'roles' => self::ROLES, 's' => $s, 'ips' => collect($ips)->values(), 'grid' => $grid, 'free' => $free, 'big' => $big, 'conflictIps' => $conflictIps, 'ranges' => $ranges,
            'edit' => $ranges->firstWhere('id', (int) $request->query('range')),
            'sites' => Site::orderBy('code')->get()]);
    }

    public function search(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $results = collect();
        if ($q !== '') {
            $mac = strtolower(preg_replace('/[^0-9a-fA-F]/', '', $q));
            $isMac = strlen($mac) >= 4 && ! preg_match('/^\d{1,3}(\.\d{1,3}){0,3}\.?$/', $q);
            $results = collect(DB::select(<<<'SQL'
                SELECT host(a.ip) AS ip, a.mac, a.last_seen, a.first_seen, r.name AS reporter, r.id AS reporter_id, i.name AS port,
                    (SELECT d.name FROM devices d WHERE d.host = host(a.ip) LIMIT 1) AS device,
                    (SELECT s.cidr::text FROM subnets s WHERE a.ip << s.cidr ORDER BY masklen(s.cidr) DESC LIMIT 1) AS subnet,
                    ml.device_id AS sw_id, sw.name AS sw_name, ml.if_index AS sw_if, si.name AS sw_port, ml.vlan AS sw_vlan, ml.first_seen AS sw_since
                FROM arp_entries a JOIN devices r ON r.id = a.reporter_id
                LEFT JOIN interfaces i ON i.device_id = a.reporter_id AND i.if_index = a.if_index
                LEFT JOIN mac_locations ml ON ml.mac = a.mac
                LEFT JOIN devices sw ON sw.id = ml.device_id
                LEFT JOIN interfaces si ON si.device_id = ml.device_id AND si.if_index = ml.if_index
                WHERE (?::boolean AND replace(a.mac, ':', '') LIKE ?) OR (NOT ?::boolean AND host(a.ip) LIKE ?)
                ORDER BY a.last_seen DESC LIMIT 200
            SQL, [$isMac, '%' . $mac . '%', $isMac, $q . '%']));
            if ($isMac) {
                // MAC yang hanya terlihat di switch (perangkat L2, atau router-nya tidak dipantau)
                $l2 = collect(DB::select(<<<'SQL'
                    SELECT ml.mac, ml.device_id AS sw_id, sw.name AS sw_name, ml.if_index AS sw_if, si.name AS sw_port, ml.vlan AS sw_vlan,
                        ml.first_seen AS sw_since, ml.last_seen
                    FROM mac_locations ml JOIN devices sw ON sw.id = ml.device_id
                    LEFT JOIN interfaces si ON si.device_id = ml.device_id AND si.if_index = ml.if_index
                    WHERE replace(ml.mac, ':', '') LIKE ? AND NOT EXISTS (SELECT 1 FROM arp_entries a WHERE a.mac = ml.mac)
                    ORDER BY ml.last_seen DESC LIMIT 200
                SQL, ['%' . $mac . '%']));
                if (strlen($mac) === 12) {
                    $full = implode(':', str_split($mac, 2));
                    $moves = collect(DB::select(<<<'SQL'
                        SELECT m.at, fd.name AS from_name, m.from_device_id, fi.name AS from_port, td.name AS to_name, m.to_device_id, ti.name AS to_port
                        FROM mac_moves m LEFT JOIN devices fd ON fd.id = m.from_device_id LEFT JOIN devices td ON td.id = m.to_device_id
                        LEFT JOIN interfaces fi ON fi.device_id = m.from_device_id AND fi.if_index = m.from_if_index
                        LEFT JOIN interfaces ti ON ti.device_id = m.to_device_id AND ti.if_index = m.to_if_index
                        WHERE m.mac = ? ORDER BY m.at DESC LIMIT 50
                    SQL, [$full]));
                }
            }
        }

        return view('ipam.search', ['q' => $q, 'results' => $results, 'l2' => $l2 ?? collect(), 'moves' => $moves ?? collect()]);
    }

    public function store(Request $request)
    {
        $d = $this->validated($request);
        $id = DB::table('subnets')->insertGetId($d + ['source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('created', "Subnet {$d['cidr']} ditambahkan");

        return redirect()->route('ipam.show', $id)->with('ok', "Subnet {$d['cidr']} ditambahkan.");
    }

    public function update(Request $request, int $subnet)
    {
        $cidr = DB::table('subnets')->where('id', $subnet)->value(DB::raw('cidr::text'));
        abort_unless($cidr, 404);
        $d = $request->validate([
            'name' => ['nullable', 'string', 'max:128'], 'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'note' => ['nullable', 'string', 'max:1000'], 'gateway' => ['nullable', 'ip'],
        ] + self::extraRules());
        $this->checkGateway($d, $cidr);
        $d = self::withVlan($d);
        DB::table('subnets')->where('id', $subnet)->update($d + ['updated_at' => now()]);
        Audit::log('updated', "Subnet #{$subnet} diubah");

        return back()->with('ok', 'Subnet disimpan.');
    }

    public function destroy(int $subnet)
    {
        $cidr = DB::table('subnets')->where('id', $subnet)->value('cidr');
        abort_unless($cidr, 404);
        DB::table('subnets')->where('id', $subnet)->delete();
        Audit::log('deleted', "Subnet {$cidr} dihapus");

        return redirect()->route('ipam.index')->with('ok', "Subnet {$cidr} dihapus beserta range peruntukannya. Catatan IP di dalamnya tetap ada.");
    }

    private function validated(Request $r): array
    {
        $d = $r->validate([
            'cidr' => ['required', 'string', 'max:43', 'regex:/^\d{1,3}(\.\d{1,3}){3}\/([8-9]|[12]\d|3[0-2])$/'],
            'name' => ['nullable', 'string', 'max:128'], 'site_id' => ['nullable', 'integer', 'exists:sites,id'],
            'note' => ['nullable', 'string', 'max:1000'], 'gateway' => ['nullable', 'ip'],
        ] + self::extraRules(), ['cidr.regex' => 'Format CIDR IPv4, mis. 10.10.5.0/24.']);
        [$ip, $bits] = explode('/', $d['cidr']);
        if (ip2long($ip) === false) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cidr' => 'Alamat IP tidak valid.']);
        }
        $d['cidr'] = long2ip(ip2long($ip) & (-1 << (32 - (int) $bits))) . '/' . $bits; // normalkan ke alamat jaringan
        if (DB::table('subnets')->where('cidr', $d['cidr'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['cidr' => "Subnet {$d['cidr']} sudah ada."]);
        }
        $this->checkGateway($d, $d['cidr']);

        return self::withVlan($d);
    }

    private static function extraRules(): array
    {
        return ['status' => ['nullable', Rule::in(array_keys(self::STATUS))], 'role' => ['nullable', 'string', 'max:32'], 'vlan_id' => ['nullable', 'integer', 'exists:vlans,id']];
    }

    /** Status bawaan aktif; VLAN terdaftar ikut mengisi nomor dan nama VLAN subnet. */
    private static function withVlan(array $d): array
    {
        $d['status'] = ($d['status'] ?? null) ?: 'active';
        if (array_key_exists('vlan_id', $d) && $d['vlan_id']) {
            $v = DB::table('vlans')->where('id', $d['vlan_id'])->first(['vid', 'name']);
            $d['vlan'] = $v->vid;
            $d['vlan_name'] = $v->name;
        }

        return $d;
    }

    /** Ambil IP kosong berikutnya di subnet (atau range peruntukan) dan langsung catat sebagai dicadangkan. */
    public function takeNext(Request $request, int $subnet)
    {
        $s = DB::selectOne('SELECT id, cidr::text AS cidr, host(network(cidr)) AS net, host(broadcast(cidr)) AS bc, masklen(cidr) AS bits, host(gateway) AS gw, status FROM subnets WHERE id = ?', [$subnet]);
        abort_unless($s, 404);
        $d = $request->validate([
            'name' => ['required', 'string', 'max:128'], 'kind' => ['required', Rule::in(array_keys(\App\Services\IpamImport::KINDS))],
            'range_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:255'],
        ], ['name.required' => 'Isi nama untuk IP yang diambil.']);
        if ($s->status === 'container') {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Subnet ini container. Ambil IP dari subnet anaknya.']);
        }
        [$from, $to] = $s->bits >= 31 ? [$s->net, $s->bc] : [long2ip(ip2long($s->net) + 1), long2ip(ip2long($s->bc) - 1)];
        $label = $s->cidr;
        if (! empty($d['range_id'])) {
            $r = DB::table('ip_ranges')->where('subnet_id', $subnet)->where('id', $d['range_id'])->first();
            abort_unless($r, 404);
            [$from, $to, $label] = [$r->start_ip, $r->end_ip, $r->purpose];
        }
        $ip = DB::transaction(function () use ($from, $to, $s, $d) {
            DB::statement('LOCK TABLE ip_records IN SHARE ROW EXCLUSIVE MODE');
            $ip = self::firstFree($from, $to, $s->gw);
            if ($ip) {
                DB::table('ip_records')->insert(['ip' => $ip, 'name' => $d['name'], 'kind' => $d['kind'], 'note' => $d['note'] ?? null,
                    'status' => 'reserved', 'source' => 'manual', 'created_at' => now(), 'updated_at' => now()]);
            }

            return $ip;
        });
        if (! $ip) {
            return back()->withErrors(['name' => "Tidak ada IP kosong di {$label}."])->withInput();
        }
        Audit::log('created', "IP {$ip} diambil untuk {$d['name']} dari {$label} (dicadangkan)");

        return back()->with('ok', "IP {$ip} dicadangkan untuk {$d['name']}. Ubah status jadi Aktif setelah perangkat terpasang.");
    }

    private function checkGateway(array $d, string $cidr): void
    {
        if (! empty($d['gateway']) && (! \App\Services\IpamImport::ip($d['gateway']) || ! \App\Services\IpamImport::inCidr($d['gateway'], $cidr))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['gateway' => "Gateway harus alamat IPv4 di dalam {$cidr}."]);
        }
    }
}
