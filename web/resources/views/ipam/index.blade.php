@extends('layouts.app')
@section('title', 'IPAM')
@section('content')
@include('ipam._nav')
<div class="kpis">
    <div class="kpi"><div class="lbl">Subnet</div><div class="val">{{ count($subnets) }}</div></div>
    <div class="kpi"><div class="lbl">IP aktif (7 hari)</div><div class="val">{{ number_format($stats->ips, 0, ',', '.') }}</div><div class="note">{{ number_format($stats->macs, 0, ',', '.') }} MAC unik</div></div>
    <div class="kpi"><div class="lbl">Router sumber ARP</div><div class="val">{{ $stats->routers }}</div><div class="note">kategori Core / Distribution / Firewall atau MikroTik</div></div>
    <div class="kpi {{ $conflicts->isNotEmpty() ? 'warn' : 'ok' }}"><div class="lbl">Konflik IP</div><div class="val">{{ $conflicts->count() }}</div><div class="note">2 MAC bergantian berulang</div></div>
</div>

@if($conflicts->isNotEmpty())
<section class="card" style="margin-bottom:16px"><div class="hd"><h2>Konflik IP aktif</h2></div><div class="bd flush"><table class="t"><tbody>
    @foreach($conflicts as $p)
        <tr class="is-down"><td class="name">{{ $p->title }}<small>{{ $p->detail }}</small></td><td class="nowrap">sejak {{ $p->started_at->format('d/m H:i') }}</td>
            <td class="right"><a class="btn sm" href="{{ route('ipam.search', ['q' => substr($p->sensor_key, 3)]) }}">Lacak</a></td></tr>
    @endforeach
</tbody></table></div></section>
@endif

@php($stTone = ['active' => 'ok', 'container' => 'info', 'reserved' => 'warn', 'deprecated' => 'muted'])
@if($fromRouter->isNotEmpty())
@php($canR = auth()->user()->can('manage-devices'))
<section class="card" style="margin-bottom:16px" id="dari-router"><div class="hd"><h2>Subnet terbaca di router, belum dicatat</h2><span class="sub">{{ $fromRouter->count() }}</span></div><div class="bd flush">
    @if($canR)<form method="post" action="{{ route('ipam.fromRouter') }}" id="rimport">@csrf</form>@endif
    <div class="table-wrap"><table class="t">
        <thead><tr>@if($canR)<th class="chk"></th>@endif<th>Network</th><th>Nama</th><th>VLAN</th><th>Gateway</th><th>Router</th><th class="num">IP terlihat</th></tr></thead>
        <tbody>@foreach($fromRouter as $r)
            <tr class="{{ $r->disabled ? 'is-off' : '' }}">@if($canR)<td class="chk"><input type="checkbox" name="cidrs[]" value="{{ $r->cidr }}" form="rimport" aria-label="Pilih {{ $r->cidr }}" @checked(! $r->dynamic && ! $r->disabled)></td>@endif
                <td class="mono">{{ $r->cidr }}</td>
                <td class="name">{{ $r->comment ?: ($r->iface ?: 'tanpa nama') }}<small>{{ $r->iface }}{{ $r->dynamic ? ', alamat dinamis (biasanya WAN)' : '' }}{{ $r->disabled ? ', nonaktif' : '' }}</small></td>
                <td class="mono">{{ $r->vlan ?? '' }}</td><td class="mono">{{ $r->gateway }}</td><td>{{ $r->router }}</td><td class="num">{{ $r->seen }}</td></tr>
        @endforeach</tbody>
    </table></div>
    @if($canR)<div class="bd" style="border-top:1px solid var(--color-rule)"><div class="filters" style="padding:0">
        <button class="btn sm primary" form="rimport"><x-icon name="plus"/>Catat yang dicentang</button>
        <span class="muted" style="font-size:12px">Nama diambil dari komentar alamat di router, gateway dari IP router di subnet itu. Bisa diubah setelahnya.</span>
    </div><x-field-error name="cidrs"/></div>@endif
</div></section>
@endif
<section class="card"><div class="hd"><h2>Subnet</h2><span class="sub">{{ count($subnets) }}{{ count($subnets) !== count($all) ? ' dari ' . count($all) : '' }} subnet</span>
        @can('manage-devices')<span class="hd-actions"><a class="btn sm primary" href="{{ route('ipam.index', ['tambah' => 1]) }}" data-modal-open="subnet-modal"><x-icon name="plus"/>Tambah subnet</a></span>@endcan</div>
    @if(count($all))
    <form class="filters" method="get">
        <select class="input" name="status" aria-label="Status"><option value="">Semua status</option>@foreach(\App\Http\Controllers\IpamController::STATUS as $k => $v)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        <select class="input" name="peran" aria-label="Peran"><option value="">Semua peran</option>@foreach(collect($all)->pluck('role')->filter()->unique()->sort() as $r)<option @selected(($f['peran'] ?? '') === $r)>{{ $r }}</option>@endforeach</select>
        <select class="input" name="site" aria-label="Site"><option value="">Semua site</option>@foreach($sites as $st)<option value="{{ $st->id }}" @selected((int) ($f['site'] ?? 0) === $st->id)>{{ $st->code }}</option>@endforeach</select>
        <button class="btn sm">Terapkan</button>
    </form>
    @endif
    <div class="bd flush">
        @if(empty($all))
            <div class="empty">Belum ada subnet.
                @if($fromRouter->isNotEmpty()) Centang subnet yang terbaca di router di atas lalu klik <b>Catat yang dicentang</b>.
                @else Subnet dari router muncul di sini setelah Mapping IP otomatis membaca router (tiap 15 menit).
                @endif
                Bisa juga impor Excel di tab <b>Impor Excel</b>, atau klik <b>Tambah subnet</b>.</div>
        @elseif(empty($subnets))
            <div class="empty">Tidak ada subnet yang cocok dengan filter.</div>
        @else
        <div class="table-wrap"><table class="t">
            <thead><tr><th>Network</th><th>Status</th><th>VLAN</th><th>Gateway</th><th>Peruntukan</th><th>Pemakaian</th><th class="num">Terpakai</th></tr></thead>
            <tbody>
            @foreach($subnets as $s)
                @php($asParent = $s->children > 0 || $s->status === 'container')
                @php($total = $s->hi - $s->lo + 1)
                @php($pct = $asParent ? ($total ? min(100, $s->child_cover / $total * 100) : 0) : ($s->size > 0 ? min(100, $s->used / $s->size * 100) : 0))
                <tr>
                    <td class="name"><span class="tree-ind" style="--d:{{ array_filter($f) ? 0 : $s->depth }}">@if($s->depth && ! array_filter($f))<span class="tree-arm" aria-hidden="true"></span>@endif<a class="mono" href="{{ route('ipam.show', $s->id) }}">{{ $s->cidr }}</a></span>
                        <small style="padding-left:calc({{ array_filter($f) ? 0 : $s->depth }} * 18px)">{{ $s->name ?: 'tanpa nama' }}{{ $s->role && strcasecmp($s->role, (string) $s->name) !== 0 ? ', ' . $s->role : '' }}{{ $s->site ? ', ' . $s->site : '' }}{{ $s->children ? ', ' . $s->children . ' subnet anak' : '' }}</small></td>
                    <td><span class="badge plain {{ $stTone[$s->status] ?? '' }}">{{ \App\Http\Controllers\IpamController::STATUS[$s->status] ?? $s->status }}</span></td>
                    <td class="nowrap">{{ $s->vlan ? $s->vlan : '' }}@if($s->vlan_name)<small class="muted" style="display:block">{{ $s->vlan_name }}</small>@endif</td>
                    <td class="mono">{{ $s->gateway ?? '' }}</td>
                    <td class="name">@if($asParent)<span class="muted">{{ $s->children ? 'dibagi ke subnet anak' : 'container kosong' }}</span>@else @can('manage-devices')<a href="{{ route('ipam.show', $s->id) }}#peruntukan">{{ $s->purposes ?? 'belum diatur' }}</a>@else{{ $s->purposes ?? 'belum diatur' }}@endcan<small>{{ $s->recorded ? $s->recorded . ' IP tercatat' : '' }}</small>@endif</td>
                    <td style="min-width:140px"><div class="bar {{ $pct >= 90 ? 'crit' : ($pct >= 75 ? 'warn' : '') }}"><span style="width:{{ max(1, $pct) }}%"></span></div></td>
                    <td class="num nowrap">@if($asParent){{ round($pct) }}% terbagi<small class="muted" style="display:block">{{ number_format($s->child_cover, 0, ',', '.') }} / {{ number_format($total, 0, ',', '.') }}</small>@else{{ $s->used }} / {{ number_format($s->size, 0, ',', '.') }}@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></section>
<div class="grid g-2" style="margin-top:var(--space-lg)">
        <section class="card"><div class="hd"><h2>MAC pindah port</h2><span class="sub">7 hari, {{ number_format($tracked, 0, ',', '.') }} MAC terlacak</span></div><div class="bd flush">
            @if(empty($moves))<div class="empty">Tidak ada perangkat yang pindah port. Lokasi MAC dibaca dari tabel MAC switch kategori Core, Distribution, dan Access.</div>@else
            <table class="t"><tbody>
            @foreach($moves as $m)
                <tr><td class="name"><a class="mono" href="{{ route('ipam.search', ['q' => $m->mac]) }}">{{ $m->mac }}</a>@if($m->ip) <span class="mono muted">{{ $m->ip }}</span>@endif
                    <small>{{ $m->from_name ?? 'perangkat dihapus' }}{{ $m->from_port ? ', ' . $m->from_port : '' }} ke {{ $m->to_name ?? 'perangkat dihapus' }}{{ $m->to_port ? ', ' . $m->to_port : '' }}</small></td>
                    <td class="right nowrap muted">{{ \Illuminate\Support\Carbon::parse($m->at)->format('d/m H.i') }}</td></tr>
            @endforeach
            </tbody></table>@endif
        </div></section>
        <section class="card"><div class="hd"><h2>Pergantian MAC 24 jam</h2></div><div class="bd flush">
            @if($changes->isEmpty())<div class="empty">Tidak ada.</div>@else
            <table class="t"><tbody>
                @foreach($changes as $c)
                    <tr><td class="mono" style="font-size:12.5px"><a href="{{ route('ipam.search', ['q' => $c->ip]) }}">{{ $c->ip }}</a><div class="muted">{{ $c->old_mac }} jadi {{ $c->new_mac }}</div></td>
                        <td class="right nowrap" style="font-size:12.5px">{{ \Illuminate\Support\Carbon::parse($c->at)->format('H:i') }}<div class="muted">{{ $c->reporter }}</div></td></tr>
                @endforeach
            </tbody></table>@endif
            <p class="muted" style="font-size:12px;margin:0;padding:10px 14px">Satu kali berganti biasanya wajar (DHCP / ganti perangkat). Konflik baru dinyatakan bila dua MAC bergantian berulang.</p>
        </div></section>
</div>
@can('manage-devices')
<x-modal id="subnet-modal" title="Tambah subnet" :open="(bool) (request('tambah') || request('cidr') || $errors->any())" :close="route('ipam.index')">
    <form method="post" action="{{ route('ipam.store') }}" class="form">
                @csrf
                <div class="field"><label for="cidr">Subnet (CIDR)</label><input class="input mono @error('cidr') is-err @enderror" id="cidr" name="cidr" value="{{ old('cidr', request('cidr')) }}" placeholder="10.10.5.0/24" required><x-field-error name="cidr"/></div>
                <div class="field"><label for="name">Nama</label><input class="input" id="name" name="name" value="{{ old('name') }}" placeholder="CCTV Pit A"></div>
                <div class="row">
                    <div class="field"><label for="status">Status</label><select class="input" id="status" name="status">@foreach(\App\Http\Controllers\IpamController::STATUS as $k => $v)<option value="{{ $k }}" @selected(old('status', 'active') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="field"><label for="role">Peran</label><input class="input" id="role" name="role" list="roles" value="{{ old('role') }}" maxlength="32" placeholder="CCTV, WiFi tamu"></div>
                </div>
                <datalist id="roles">@foreach($roles as $r)<option value="{{ $r }}">@endforeach</datalist>
                @if($vlans->isNotEmpty())<div class="field"><label for="vlan_id">VLAN terdaftar</label><select class="input" id="vlan_id" name="vlan_id"><option value="">tidak ada</option>@foreach($vlans as $v)<option value="{{ $v->id }}" @selected((int) old('vlan_id') === $v->id)>{{ $v->vid }} {{ $v->name }}{{ $v->grp ? ', ' . $v->grp : '' }}</option>@endforeach</select></div>@endif
                <div class="row">
                    <div class="field"><label for="gateway">Gateway</label><input class="input mono @error('gateway') is-err @enderror" id="gateway" name="gateway" value="{{ old('gateway') }}" placeholder="10.10.5.1"><x-field-error name="gateway"/></div>
                    <div class="field"><label for="site_id">Site</label><select class="input" id="site_id" name="site_id"><option value="">tidak ada</option>@foreach($sites as $st)<option value="{{ $st->id }}">{{ $st->code }}</option>@endforeach</select></div>
                </div>
                <div class="form-foot"><a class="btn" href="{{ route('ipam.index') }}" data-modal-cancel>Batal</a><button class="btn primary"><x-icon name="plus"/>Tambah subnet</button></div>
            </form>
</x-modal>
@endcan
@endsection
