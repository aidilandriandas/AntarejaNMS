@extends('layouts.app')
@section('title', 'Daftar job')
@section('content')
<div class="page-head">
    <div><div class="crumbs"><a href="{{ route('launcher') }}">Dashboard</a> / <a href="{{ route('job.dashboard') }}">Job</a> / Daftar</div><h1>Daftar job</h1>
        <p>Semua pekerjaan tim. Urutan: lewat tenggat dulu, lalu prioritas, lalu tenggat terdekat.</p></div>
    <div class="actions">@can('manage-devices')<a class="btn primary" href="{{ route('job.create') }}"><x-icon name="plus"/>Tambah job</a>@endcan</div>
</div>
<div class="seg" style="margin-bottom:var(--space-md)">
    @foreach(\App\Http\Controllers\Job\JobController::TABS as $k => $v)
    <a class="btn sm {{ $tab === $k ? 'primary' : '' }}" href="{{ route('job.list', ['tab' => $k] + request()->only('q', 'pic', 'site', 'prioritas')) }}">{{ $v }}</a>
    @endforeach
</div>
<section class="card">
    <form class="filters" method="get"><input type="hidden" name="tab" value="{{ $tab }}">
        <input class="input" type="search" name="q" value="{{ request('q') }}" placeholder="Cari job" aria-label="Cari job">
        <select class="input" name="pic" aria-label="PIC" data-autosubmit><option value="">Semua PIC</option><option value="saya" @selected(request('pic') === 'saya')>Job saya</option>
            @foreach($users as $u)<option value="{{ $u->id }}" @selected(request('pic') == $u->id)>{{ $u->name }}</option>@endforeach</select>
        <select class="input" name="prioritas" aria-label="Prioritas" data-autosubmit><option value="">Semua prioritas</option>
            @foreach(\App\Models\Job::PRIORITIES as $k => [$l])<option value="{{ $k }}" @selected(request('prioritas') === $k)>{{ $l }}</option>@endforeach</select>
        <select class="input" name="site" aria-label="Site" data-autosubmit><option value="">Semua site</option>
            @foreach($sites as $s)<option value="{{ $s->id }}" @selected(request('site') == $s->id)>{{ $s->code }}</option>@endforeach</select>
    </form>
    <div class="bd flush">
    @if($jobs->isEmpty())<div class="empty"><x-icon name="check"/>Tidak ada job di sini.</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Prioritas</th><th>Job</th><th>Status</th><th>PIC</th><th>Tenggat</th></tr></thead>
        <tbody>
        @foreach($jobs as $j)
            @php($due = $j->dueInfo())
            <tr class="{{ $due && $due[1] === 'crit' ? 'is-down' : (in_array($j->status, ['done', 'cancelled']) ? 'is-off' : '') }}">
                <td><span class="badge plain {{ $j->priorityTone() }}">{{ $j->priorityLabel() }}</span></td>
                <td class="name"><a href="{{ route('job.show', $j) }}">{{ $j->title }}</a><small>#{{ $j->id }}{{ $j->site ? ', ' . $j->site->code : '' }}{{ $j->device ? ', ' . $j->device->name : '' }}</small></td>
                <td><span class="badge {{ $j->statusTone() }}">{{ $j->statusLabel() }}</span>
                    @if($j->status === 'progress')<div class="jbar sm"><span style="width:{{ $j->progress }}%"></span><b>{{ $j->progress }}%</b></div>@endif
                    @if($j->status === 'waiting' && $j->waiting_for)<small class="muted" style="display:block">{{ $j->waiting_for }}</small>@endif</td>
                <td>{{ $j->assignee?->name ?? 'belum ada' }}</td>
                <td class="nowrap">@if($due)<span class="job-due {{ $due[1] }}">{{ $due[0] }}</span>@else<span class="muted">tanpa tenggat</span>@endif</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @include('partials.pager', ['p' => $jobs])
    @endif
    </div>
</section>
@endsection
