@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
    <div><h1>Dashboard</h1><p>Pintu masuk ke aplikasi tim. Klik tombol untuk membuka.</p></div>
    @can('manage-devices')<div class="actions">
        <a class="btn" href="{{ route('launcher.links.index') }}"><x-icon name="edit"/>Atur web</a>
        <a class="btn primary" href="{{ route('launcher.links.create') }}"><x-icon name="plus"/>Tambah web</a>
    </div>@endcan
</div>

@if(\App\Support\Fitur::on('cc'))
<div class="section-label">Aplikasi ANTAREJA</div>
<div class="app-grid">
    <a class="app-tile c-amber" href="{{ route('cc') }}">
        <span class="app-ico" aria-hidden="true"><x-icon name="monitor"/></span>
        <span class="app-txt"><b>Command Center</b><small>Layar video wall tambang: status area, peta, CCTV bergantian, info blasting dan K3</small>
            @if($notices)<span class="app-stats"><span>{{ $notices }} info operasional tayang</span></span>@endif</span>
    </a>
</div>
@endif

<div class="section-label">Web lain</div>
@if($links->isEmpty())
    <div class="card"><div class="bd"><div class="empty">Belum ada web di sini.
        @can('manage-devices') Klik <b>Tambah web</b> untuk memasang tombol ke aplikasi lain, mis. Grafana, aplikasi tiket, atau portal vendor. @endcan</div></div></div>
@else
    <div class="app-grid">
        @foreach($links as $link)@include('launcher._tile')@endforeach
    </div>
@endif
@endsection
