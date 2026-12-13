@extends('layouts.app')
@section('title', 'Job #' . $job->id)
@php($due = $job->dueInfo())
@section('content')
<div class="page-head">
    <div><div class="crumbs"><a href="{{ route('kerja.dashboard') }}">Dashboard</a> / <a href="{{ route('kerja.jobs.index') }}">Job</a> / #{{ $job->id }}</div>
        <h1>{{ $job->title }}</h1>
        <div class="meta" style="margin-top:8px;align-items:center">
            <span><span class="badge {{ $job->statusTone() }}">{{ $job->statusLabel() }}</span> <span class="badge plain {{ $job->priorityTone() }}">{{ $job->priorityLabel() }}</span></span>
            <span>PIC {{ $job->assignee?->name ?? 'belum ada' }}</span>
            @if($due)<span class="job-due {{ $due[1] }}"><x-icon name="clock"/>Tenggat {{ $due[0] }}</span>@endif
        </div></div>
    @can('manage-devices')
    <div class="actions">
        <a class="btn" href="{{ route('kerja.jobs.edit', $job) }}"><x-icon name="edit"/>Ubah</a>
        @if(auth()->user()->can('admin') || $job->created_by === auth()->id())
        <form method="post" action="{{ route('kerja.jobs.destroy', $job) }}" data-confirm="Hapus job {{ $job->title }} beserta riwayatnya?">@csrf @method('DELETE')<button class="btn danger"><x-icon name="trash"/>Hapus</button></form>
        @endif
    </div>
    @endcan
</div>

<div class="grid g-main">
    <div class="stack">
        <section class="card"><div class="hd"><h2>Rincian</h2></div><div class="bd">
            @if($job->description)<p class="job-desc">{{ $job->description }}</p>@else<p class="muted" style="margin:0">Tidak ada rincian.</p>@endif
            <div class="jbar lg" role="progressbar" aria-valuenow="{{ $job->progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="Progres {{ $job->progress }}%" style="margin-top:var(--space-md)"><span style="width:{{ $job->progress }}%"></span><b>{{ $job->progress }}%</b></div>
            <dl class="facts" style="margin-top:var(--space-md)">
                @if($job->status === 'waiting')<dt>Menunggu</dt><dd>{{ $job->waiting_for ?: 'tidak disebut' }}</dd>@endif
                <dt>Site</dt><dd>{{ $job->site ? $job->site->code . ' (' . $job->site->name . ')' : 'Tanpa site' }}</dd>
                @if($job->device)<dt>Perangkat</dt><dd><a href="{{ route('devices.show', $job->device) }}">{{ $job->device->name }}</a> <x-status :device="$job->device"/></dd>@endif
                <dt>Dibuat</dt><dd>{{ $job->created_at->format('d/m/Y H:i') }} oleh {{ $job->creator?->name ?? 'tidak diketahui' }}</dd>
                @if($job->started_at)<dt>Mulai dikerjakan</dt><dd>{{ $job->started_at->format('d/m/Y H:i') }}</dd>@endif
                @if($job->done_at)<dt>Selesai</dt><dd>{{ $job->done_at->format('d/m/Y H:i') }}@if($job->started_at), {{ \App\Support\Fmt::duration((int) $job->started_at->diffInSeconds($job->done_at)) }} sejak mulai @endif</dd>@endif
            </dl>
        </div></section>

        <section class="card"><div class="hd"><h2>Riwayat</h2><span class="sub">{{ $job->notes->count() }} catatan</span></div><div class="bd">
            @if($job->notes->isEmpty())<p class="muted" style="margin:0">Belum ada catatan.</p>@else
            <ol class="job-log">
                @foreach($job->notes as $n)
                <li class="{{ $n->kind }}"><div class="job-log-hd"><b>{{ $n->user?->name ?? 'sistem' }}</b><time datetime="{{ $n->created_at->toIso8601String() }}">{{ $n->created_at->format('d/m/Y H:i') }}</time></div>
                    <div class="job-log-body">{{ $n->body }}</div></li>
                @endforeach
            </ol>@endif
        </div></section>
    </div>

    @can('manage-devices')
    <section class="card"><div class="hd"><h2>Update progres</h2></div><div class="bd">
        <form method="post" action="{{ route('kerja.jobs.progress', $job) }}" class="form">@csrf
            <div class="field"><label for="p_status">Status</label><select class="input" id="p_status" name="status">
                @foreach(\App\Models\Job::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(old('status', $job->status) === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="field" data-show-if="status=waiting"><label for="p_wait">Menunggu apa</label><input class="input" id="p_wait" name="waiting_for" value="{{ old('waiting_for', $job->waiting_for) }}" maxlength="160"></div>
            <div class="field" data-show-if="status=pending,progress,waiting"><label for="p_progress">Progres (%)</label><input class="input mono" id="p_progress" name="progress" type="number" min="0" max="100" step="5" value="{{ old('progress', $job->progress) }}"></div>
            <div class="field"><label for="p_note">Catatan <span class="muted">(opsional)</span></label><textarea class="input @error('note') is-err @enderror" id="p_note" name="note" rows="4" placeholder="Apa yang sudah dikerjakan, kendala, langkah berikutnya">{{ old('note') }}</textarea><x-field-error name="note"/></div>
            <button class="btn primary">Simpan update</button>
        </form>
    </div></section>
    @endcan
</div>
@endsection
