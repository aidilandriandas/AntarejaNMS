@extends('layouts.app')
@section('title', 'Grafik trafik')
@section('content')
@php($ranges = ['6h' => '6 jam', '24h' => '24 jam', '7d' => '7 hari', '30d' => '30 hari'])
<div class="page-head">
    <div><h1>Grafik trafik</h1><p>Trafik tiap perangkat dalam satu layar: jumlah semua port fisik, masuk di atas garis nol dan keluar di bawahnya. Klik grafik untuk membuka perangkatnya.</p></div>
    <div class="actions"><div class="seg" role="group" aria-label="Rentang waktu">
        @foreach($ranges as $k => $v)<a class="{{ $range === $k ? 'on' : '' }}" href="{{ route('graphs.index', array_merge($f, ['range' => $k])) }}">{{ $v }}</a>@endforeach
    </div></div>
</div>

<form method="get" action="{{ route('graphs.index') }}" class="filters" style="margin-bottom:var(--space-md)">
    <input type="hidden" name="range" value="{{ $range }}">
    <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Cari nama atau IP perangkat" aria-label="Cari perangkat" style="min-width:240px">
    <select class="input" name="site" aria-label="Site" style="width:auto"><option value="">Semua site</option>@foreach($sites as $s)<option value="{{ $s->id }}" @selected((int) ($f['site'] ?? 0) === $s->id)>{{ $s->code }}</option>@endforeach</select>
    <select class="input" name="category" aria-label="Kategori" style="width:auto"><option value="">Semua kategori</option>@foreach(\App\Models\Device::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(($f['category'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
    <button class="btn sm">Terapkan</button>
    @if(array_filter($f))<a class="btn sm" href="{{ route('graphs.index', ['range' => $range]) }}">Reset</a>@endif
    <span class="graph-key"><span><i class="ck-key k-area" style="--k:var(--color-series-in)"></i>Masuk, di atas nol</span><span><i class="ck-key k-area" style="--k:var(--color-series-out)"></i>Keluar, di bawah nol</span></span>
</form>

@if($devices->isEmpty())
    <div class="card"><div class="empty">{{ array_filter($f) ? 'Tidak ada perangkat yang cocok dengan filter.' : 'Belum ada perangkat SNMP dengan data port. Grafik muncul setelah pembacaan SNMP pertama.' }}</div></div>
@else
<div class="graph-grid" data-graphs data-url="{{ route('graphs.data', ['range' => $range]) }}" data-range="{{ $range }}">
    @foreach($devices as $d)
        <a class="graph-card" href="{{ route('devices.show', $d) }}" data-graph="{{ $d->id }}">
            <div class="graph-hd"><span class="dot {{ $d->status === 'down' ? 'down' : ($d->status === 'up' ? 'up' : 'idle') }}" aria-hidden="true"></span>
                <b>{{ $d->name }}</b><small>{{ $d->site?->code ?? 'tanpa site' }}</small></div>
            <div class="graph-now" data-graph-now><span class="muted">memuat</span></div>
            <div class="graph-plot" data-graph-plot></div>
        </a>
    @endforeach
</div>
@if($devices->hasPages())<div class="pager" style="margin-top:var(--space-md)">{{ $devices->links() }}</div>@endif
@endif
@endsection
