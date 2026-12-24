@extends('layouts.app')
@section('title', 'UniFi')
@section('content')
<div class="page-head"><div><h1>UniFi</h1><p>Status AP, switch, dan gateway UniFi dibaca langsung dari UniFi Controller tiap menit, jadi perangkatnya tidak perlu SNMP. ANTAREJA hanya membaca, tidak mengubah apa pun di controller.</p></div>
    @can('admin')<div class="actions"><a class="btn primary" href="{{ route('unifi.create') }}"><x-icon name="plus"/>Tambah controller</a></div>@endcan
</div>

@if($controllers->isEmpty())
<section class="card"><div class="bd">
    <div class="empty" style="text-align:left">
        <p><strong>Belum ada controller.</strong> Cara menyambungkan:</p>
        <ol class="steps">
            <li>Di UniFi Controller, buat akun lokal khusus untuk ANTAREJA dengan peran <strong>View Only</strong> (hanya lihat). Jangan pakai akun admin, dan matikan MFA untuk akun ini.</li>
            <li>@can('admin')Tekan <a href="{{ route('unifi.create') }}">Tambah controller</a>, @else Minta admin menambahkan controller, @endcan isi alamat controller (mis. <code>https://10.17.0.20:8443</code>), username, dan password akun tadi.</li>
            <li>Perangkat UniFi muncul di sini dalam satu menit. Yang belum terdaftar di ANTAREJA otomatis ditambahkan (ping saja, tanpa SNMP).</li>
        </ol>
    </div>
</div></section>
@else

<div class="unifi-ctls">
@foreach($controllers as $c)
    <section class="card unifi-ctl {{ ! $c->enabled ? 'off' : ($c->status === 'error' ? 'bad' : '') }}">
        <div class="bd">
            <div class="unifi-ctl-head">
                <div><strong>{{ $c->name }}</strong>
                    <small class="mono">{{ $c->url }}{{ $c->site !== 'default' ? ', site ' . $c->site : '' }}</small></div>
                @if(! $c->enabled)<span class="badge">Nonaktif</span>
                @elseif($c->status === 'ok')<span class="badge ok">Terbaca</span>
                @elseif($c->status === 'error')<span class="badge crit">Gagal dibaca</span>
                @else<span class="badge">Menunggu</span>@endif
            </div>
            @if($c->status === 'error' && $c->last_error)<p class="unifi-err">{{ $c->last_error }}</p>@endif
            @if($hl = $c->healthList())
            <div class="unifi-health" aria-label="Kesehatan site">
                @foreach($hl as $h)<span class="badge {{ $h['tone'] }}" title="{{ $h['label'] }} {{ $h['status'] }}">{{ $h['label'] }}: {{ $h['status'] }}</span>@endforeach
            </div>
            @endif
            <p class="muted unifi-meta">{{ $c->device_count }} perangkat{{ $c->kindLabel() ? ', ' . $c->kindLabel() : '' }}{{ $c->last_at ? ', dibaca ' . $c->last_at->diffForHumans() : '' }}</p>
            @can('admin')
            <div class="unifi-ctl-act">
                <form method="post" action="{{ route('unifi.run', $c) }}">@csrf<button class="btn sm"><x-icon name="refresh"/>Baca sekarang</button></form>
                <a class="btn sm" href="{{ route('unifi.edit', $c) }}"><x-icon name="edit"/>Ubah</a>
            </div>
            @endcan
        </div>
    </section>
@endforeach
</div>

<div class="kpis">
    <a class="kpi" href="{{ route('unifi.index') }}"><div class="lbl">Perangkat UniFi</div><div class="val">{{ $stats['total'] }}</div></a>
    <a class="kpi {{ $stats['down'] ? 'crit' : '' }}" href="{{ route('unifi.index', ['kondisi' => 'putus']) }}"><div class="lbl">Terputus dari controller</div><div class="val">{{ $stats['down'] }}</div></a>
    <div class="kpi"><div class="lbl">Klien tersambung</div><div class="val">{{ number_format($stats['clients'], 0, ',', '.') }}</div></div>
    <a class="kpi {{ $stats['update'] ? 'warn' : '' }}" href="{{ route('unifi.index', ['kondisi' => 'update']) }}"><div class="lbl">Bisa di-update</div><div class="val">{{ $stats['update'] }}</div><div class="note">firmware baru tersedia di controller</div></a>
    <a class="kpi" href="{{ route('unifi.index', ['kondisi' => 'belum']) }}"><div class="lbl">Belum tertaut</div><div class="val">{{ $stats['unlinked'] }}</div><div class="note">tidak punya IP, atau tambah otomatis mati</div></a>
</div>

<section class="card">
    <form class="filters" method="get">
        <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Cari nama, model, IP, atau MAC" aria-label="Cari" style="min-width:240px">
        <select class="input" name="kondisi" aria-label="Kondisi" data-autosubmit><option value="">Semua kondisi</option>
            @foreach(['putus' => 'Terputus', 'update' => 'Bisa di-update', 'belum' => 'Belum tertaut'] as $k => $v)<option value="{{ $k }}" @selected(($f['kondisi'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        @if($types->count() > 1)
        <select class="input" name="jenis" aria-label="Jenis" data-autosubmit><option value="">Semua jenis</option>
            @foreach($types as $t)<option value="{{ $t }}" @selected(($f['jenis'] ?? '') === $t)>{{ \App\Models\UnifiDevice::TYPES[$t] ?? $t }}</option>@endforeach</select>
        @endif
        @if($controllers->count() > 1)
        <select class="input" name="controller" aria-label="Controller" data-autosubmit><option value="">Semua controller</option>
            @foreach($controllers as $c)<option value="{{ $c->id }}" @selected((int) ($f['controller'] ?? 0) === $c->id)>{{ $c->name }}</option>@endforeach</select>
        @endif
        <button class="btn">Saring</button>
    </form>
    <div class="bd flush">
    @if($devices->isEmpty())
        <div class="empty">{{ array_filter($f) ? 'Tidak ada perangkat yang cocok.' : 'Belum ada perangkat terbaca. Tunggu satu menit, atau tekan Baca sekarang di kartu controller.' }}</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Perangkat</th><th>Jenis</th><th>Status</th><th class="num">Klien</th><th>Uptime</th><th>Firmware</th>@if($controllers->count() > 1)<th>Controller</th>@endif</tr></thead>
        <tbody>
        @foreach($devices as $d)
            <tr class="{{ $d->disabled || ! $d->adopted ? 'is-off' : '' }}">
                <td class="name">@if($d->device)<a href="{{ route('devices.show', $d->device) }}">{{ $d->name }}</a>@else{{ $d->name }}@endif
                    <small class="mono">{{ collect([$d->ip, $d->mac])->filter()->implode(', ') }}</small></td>
                <td class="name">{{ $d->typeLabel() }}<small>{{ $d->model }}</small></td>
                <td><span class="badge {{ $d->stateTone() }}">{{ $d->stateLabel() }}</span>
                    @if($d->offline() && $d->state_since)<div class="muted" style="font-size:12px">sejak {{ $d->state_since->diffForHumans() }}</div>@endif</td>
                <td class="num">{{ $d->clients ?? '' }}</td>
                <td>{{ $d->offline() ? '' : \App\Support\Wireless::uptime($d->uptime_s ? (int) $d->uptime_s : null) }}</td>
                <td class="mono">{{ $d->version }}@if($d->upgradable)<div><span class="badge warn plain">update{{ $d->upgrade_to ? ' ke ' . $d->upgrade_to : '' }}</span></div>@endif</td>
                @if($controllers->count() > 1)<td>{{ $d->controller?->name }}</td>@endif
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
    </div>
</section>
@endif
@endsection
