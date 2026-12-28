@extends('layouts.app')
@section('title', 'IPAM, Dari router')
@section('content')
@include('ipam._nav')

<div class="kpis">
    <div class="kpi"><div class="lbl">Alamat terbaca</div><div class="val">{{ $stats['total'] }}</div><div class="note">dari lease DHCP dan ARP</div></div>
    <a class="kpi ok" href="{{ route('ipam.seen', ['koneksi' => 'online']) }}"><div class="lbl">Online</div><div class="val">{{ $pcount['online'] ?? 0 }}</div><div class="note">lease bound atau ada di ARP</div></a>
    <a class="kpi" href="{{ route('ipam.seen', ['koneksi' => 'waiting']) }}"><div class="lbl">Waiting</div><div class="val">{{ $pcount['waiting'] ?? 0 }}</div><div class="note">ada lease, klien tidak terhubung</div></a>
    <a class="kpi {{ ($pcount['nodhcp'] ?? 0) ? 'warn' : '' }}" href="{{ route('ipam.seen', ['koneksi' => 'nodhcp']) }}"><div class="lbl">Tanpa lease DHCP</div><div class="val">{{ $pcount['nodhcp'] ?? 0 }}</div><div class="note">online di ARP, IP statis atau DHCP lain</div></a>
    <a class="kpi {{ $stats['new'] ? 'warn' : '' }}" href="{{ route('ipam.seen', ['status' => 'baru']) }}"><div class="lbl">Belum dipantau</div><div class="val">{{ $stats['new'] }}</div></a>
    <div class="kpi"><div class="lbl">Router sumber</div><div class="val">{{ $sources->count() }}</div></div>
</div>

<section class="card">
    <div class="hd"><h2>Router sumber</h2>
        @can('manage-devices')<form method="post" action="{{ route('ipam.seen.refresh') }}">@csrf<button class="btn sm"><x-icon name="refresh"/>Baca sekarang</button></form>@endcan
    </div>
    <div class="bd">
    @if($sources->isEmpty())
        <p class="muted">Belum ada router yang dibaca. Buka perangkat router MikroTik atau FortiGate, pilih <b>Ubah</b>, lalu isi bagian <b>Mapping IP otomatis</b>. Lease DHCP dan tabel ARP beserta nama host dan komentarnya dibaca tiap 15 menit, hanya baca.</p>
    @else
        <div class="table-wrap"><table class="t">
            <thead><tr><th>Router</th><th>Cara baca</th><th>Terakhir dibaca</th><th class="num">Alamat</th><th>Status</th></tr></thead>
            <tbody>@foreach($sources as $s)
                <tr><td class="name"><a href="{{ route('devices.show', $s->id) }}">{{ $s->name }}</a><small class="mono">{{ $s->host }}</small></td>
                    <td>{{ \App\Models\Device::IPMAP_KINDS[$s->ipmap_kind] ?? $s->ipmap_kind }}</td>
                    <td>{{ $s->ipmap_at ? $s->ipmap_at->diffForHumans() : 'belum' }}@if($s->ipmap_requested) <span class="badge info">menunggu baca ulang</span>@endif</td>
                    <td class="num">{{ $s->ipmap_count ?? '' }}</td>
                    <td>@if($s->ipmap_at === null)<span class="muted">menunggu putaran pertama</span>@elseif($s->ipmap_ok)<span class="badge ok">OK</span>@else<span class="txt-crit">{{ $s->ipmap_error }}</span>@endif</td></tr>
            @endforeach</tbody>
        </table></div>
    @endif
    </div>
</section>

<section class="card">
    <form class="filters" method="get">
        <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="IP, MAC, atau nama" aria-label="Cari">
        <select class="input" name="router" aria-label="Router"><option value="">Semua router</option>
            @foreach($sources as $s)<option value="{{ $s->id }}" @selected((int) ($f['router'] ?? 0) === $s->id)>{{ $s->name }}</option>@endforeach</select>
        <select class="input" name="status" aria-label="Status"><option value="">Semua</option>
            <option value="baru" @selected(($f['status'] ?? '') === 'baru')>Belum dipantau</option>
            <option value="dipantau" @selected(($f['status'] ?? '') === 'dipantau')>Sudah dipantau</option>
            <option value="tanpa-nama" @selected(($f['status'] ?? '') === 'tanpa-nama')>Tanpa nama</option></select>
        <select class="input" name="koneksi" aria-label="Koneksi"><option value="">Semua koneksi</option>
            @foreach(['online' => 'Online', 'waiting' => 'Waiting', 'nodhcp' => 'Online tanpa lease DHCP', 'off' => 'Tidak terhubung'] as $k => $v)<option value="{{ $k }}" @selected(($f['koneksi'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        <button class="btn sm">Terapkan</button>
    </form>
    @php($canAdd = auth()->user()->can('manage-devices'))
    @if($canAdd && $rows->isNotEmpty())
    <form id="pantau" method="post" action="{{ route('ipam.seen.monitor') }}" class="bulkbar">@csrf
        <span class="muted">Centang alamat yang ingin dipantau dengan ping, ubah namanya bila perlu, lalu</span>
        <select class="input" name="category" aria-label="Kategori perangkat baru">@foreach($categories as $k => $v)<option value="{{ $k }}" @selected($k === 'other')>{{ $v }}</option>@endforeach</select>
        <button class="btn sm primary">Pantau yang dicentang</button><x-field-error name="ips"/>
    </form>
    @endif
    <div class="bd flush">
    @if($rows->isEmpty())
        <div class="empty"><x-icon name="search"/>{{ $sources->isEmpty() ? 'Belum ada data. Aktifkan Mapping IP otomatis di router dulu.' : 'Tidak ada alamat yang cocok.' }}</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr>@if($canAdd)<th class="chk"><span class="sr-only">Pilih</span></th>@endif<th>IP</th><th>Nama</th><th>MAC</th><th>Dari</th><th>Koneksi</th><th>Terakhir aktif</th><th>Di ANTAREJA</th></tr></thead>
        <tbody>@foreach($rows as $r)
            @php($nm = $r->name ?: $r->rec_name)
            <tr>
                @if($canAdd)<td class="chk">@unless($r->device_id)<input type="checkbox" name="ips[]" value="{{ $r->addr }}" form="pantau" aria-label="Pilih {{ $r->addr }}">@endunless</td>@endif
                <td class="mono nowrap">{{ $r->addr }}</td>
                <td>@if(! $r->device_id && $canAdd)<input class="input sm" name="names[{{ $r->addr }}]" value="{{ $nm }}" maxlength="255" form="pantau" placeholder="tanpa nama" aria-label="Nama {{ $r->addr }}">@else{{ $nm ?: '' }}@endif
                    @if($r->hostname && $r->hostname !== $nm)<small class="muted" style="display:block">host {{ $r->hostname }}</small>@endif</td>
                <td class="mono nowrap">{{ $r->mac }}</td>
                <td class="nowrap">{{ $r->dhcp ? 'DHCP' : 'ARP' }}{{ $r->static ? ' statis' : '' }}{{ $r->status ? ', ' . $r->status : '' }}<small class="muted" style="display:block">{{ $r->reporter }}{{ $r->iface ? ', ' . $r->iface : '' }}</small></td>
                <td class="nowrap">@include('ipam._presence', ['p' => $presence[$r->addr] ?? null])</td>
                @php($act = ($presence[$r->addr] ?? null)?->active_at)
                <td class="nowrap">{{ $act ? \Illuminate\Support\Carbon::parse($act)->diffForHumans() : 'belum pernah' }}</td>
                <td>@if($r->device_id)<a href="{{ route('devices.show', $r->device_id) }}">{{ $r->device_name }}</a>@else<span class="muted">belum dipantau</span>@endif</td>
            </tr>
        @endforeach</tbody>
    </table></div>
    @endif
    </div>
    @include('partials.pager', ['p' => $rows])
</section>
@endsection
