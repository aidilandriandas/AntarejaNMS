@extends('layouts.app')
@section('title', 'Dashboard')
@section('content')
<div class="page-head">
    <div><h1>Dashboard</h1><p>Pekerjaan tim: apa yang sedang dikerjakan, apa yang masih tertunda, dan mana yang sudah lewat tenggat.</p></div>
    <div class="actions">
        <div class="seg"><a class="btn sm {{ $mine ? '' : 'primary' }}" href="{{ route('kerja.dashboard') }}">Semua</a><a class="btn sm {{ $mine ? 'primary' : '' }}" href="{{ route('kerja.dashboard', ['saya' => 1]) }}">Job saya</a></div>
        <a class="btn" href="{{ route('kerja.jobs.index', $mine ? ['pic' => 'saya'] : []) }}"><x-icon name="list"/>Daftar job</a>
        @can('manage-devices')<a class="btn primary" href="{{ route('kerja.jobs.create') }}"><x-icon name="plus"/>Tambah job</a>@endcan
    </div>
</div>

<div class="kpis">
    <a class="kpi {{ $counts->progress ? 'warn' : '' }}" href="{{ route('kerja.jobs.index', ['tab' => 'progress'] + ($mine ? ['pic' => 'saya'] : [])) }}"><div class="lbl">Dikerjakan</div><div class="val">{{ $counts->progress }}</div></a>
    <a class="kpi" href="{{ route('kerja.jobs.index', ['tab' => 'pending'] + ($mine ? ['pic' => 'saya'] : [])) }}"><div class="lbl">Pending</div><div class="val">{{ $counts->pending }}</div><div class="note">belum dimulai</div></a>
    <a class="kpi" href="{{ route('kerja.jobs.index', ['tab' => 'waiting'] + ($mine ? ['pic' => 'saya'] : [])) }}"><div class="lbl">Menunggu</div><div class="val">{{ $counts->waiting }}</div><div class="note">barang, vendor, izin</div></a>
    <a class="kpi {{ $counts->overdue ? 'crit' : 'ok' }}" href="{{ route('kerja.jobs.index', $mine ? ['pic' => 'saya'] : []) }}"><div class="lbl">Lewat tenggat</div><div class="val">{{ $counts->overdue }}</div></a>
    <a class="kpi" href="{{ route('kerja.jobs.index', ['tab' => 'done'] + ($mine ? ['pic' => 'saya'] : [])) }}"><div class="lbl">Selesai 7 hari</div><div class="val">{{ $counts->done7 }}</div></a>
</div>

@if($attention->isNotEmpty())
<section class="card job-attn"><div class="hd"><h2>Perlu perhatian</h2><span class="sub">lewat tenggat atau jatuh tempo 3 hari ini</span></div>
    <ul class="job-list">@foreach($attention as $j)@include('kerja._row', ['quick' => true])@endforeach</ul></section>
@endif

<div class="grid g-2">
    <section class="card"><div class="hd"><h2>Sedang dikerjakan</h2><a class="sub" href="{{ route('kerja.jobs.index', ['tab' => 'progress'] + ($mine ? ['pic' => 'saya'] : [])) }}">Semua</a></div>
        @if($progress->isEmpty())<div class="empty">Belum ada job yang sedang dikerjakan.</div>@else
        <ul class="job-list">@foreach($progress as $j)@include('kerja._row', ['quick' => true])@endforeach</ul>@endif
    </section>
    <section class="card"><div class="hd"><h2>Pending dan menunggu</h2><a class="sub" href="{{ route('kerja.jobs.index', $mine ? ['pic' => 'saya'] : []) }}">Semua</a></div>
        @if($queue->isEmpty())<div class="empty">Tidak ada job yang tertunda.</div>@else
        <ul class="job-list">@foreach($queue as $j)@include('kerja._row', ['quick' => true])@endforeach</ul>@endif
    </section>
</div>

<section class="card" style="margin-top:var(--space-lg)"><div class="hd"><h2>Baru selesai</h2><span class="sub">7 hari terakhir</span></div>
    @if($done->isEmpty())<div class="empty">Belum ada job yang selesai minggu ini.</div>@else
    <ul class="job-list">
        @foreach($done as $j)
        <li class="job-item"><div class="job-main"><a class="job-title" href="{{ route('kerja.jobs.show', $j) }}">{{ $j->title }}</a>
            <div class="job-meta"><span class="badge ok">Selesai</span><span class="muted">{{ $j->done_at->diffForHumans() }}, {{ $j->assignee?->name ?? 'tanpa PIC' }}</span></div></div></li>
        @endforeach
    </ul>@endif
</section>
@endsection
