@extends('layouts.app')
@php($editing = $job->exists)
@section('title', $editing ? 'Ubah job' : 'Tambah job')
@section('content')
<div class="page-head"><div>
    <div class="crumbs"><a href="{{ route('kerja.dashboard') }}">Dashboard</a> / <a href="{{ route('kerja.jobs.index') }}">Job</a> / {{ $editing ? '#' . $job->id : 'Tambah' }}</div>
    <h1>{{ $editing ? 'Ubah job' : 'Tambah job' }}</h1></div></div>

<form method="post" action="{{ $editing ? route('kerja.jobs.update', $job) : route('kerja.jobs.store') }}" class="form" style="max-width:760px">@csrf @if($editing) @method('PUT') @endif
    <div class="field"><label for="title">Nama job</label><input class="input @error('title') is-err @enderror" id="title" name="title" value="{{ old('title', $job->title) }}" maxlength="160" required placeholder="mis. Ganti radio PTP Pit A ke Workshop">
        <x-field-error name="title"/></div>
    <div class="field"><label for="description">Rincian <span class="muted">(opsional)</span></label><textarea class="input" id="description" name="description" rows="4" placeholder="Apa yang harus dikerjakan, lokasi, kebutuhan barang">{{ old('description', $job->description) }}</textarea></div>
    <div class="row">
        <div class="field"><label for="status">Status</label><select class="input" id="status" name="status">
            @foreach(\App\Models\Job::STATUSES as $k => [$l])<option value="{{ $k }}" @selected(old('status', $job->status) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="priority">Prioritas</label><select class="input" id="priority" name="priority">
            @foreach(\App\Models\Job::PRIORITIES as $k => [$l])<option value="{{ $k }}" @selected(old('priority', $job->priority) === $k)>{{ $l }}</option>@endforeach</select></div>
    </div>
    <div class="field" data-show-if="status=waiting"><label for="waiting_for">Menunggu apa</label><input class="input" id="waiting_for" name="waiting_for" value="{{ old('waiting_for', $job->waiting_for) }}" maxlength="160" placeholder="mis. kabel FO dari gudang, jadwal shutdown, persetujuan atasan"></div>
    <div class="row">
        <div class="field"><label for="progress">Progres (%)</label><input class="input mono @error('progress') is-err @enderror" id="progress" name="progress" type="number" min="0" max="100" step="5" value="{{ old('progress', $job->progress) }}"><x-field-error name="progress"/></div>
        <div class="field"><label for="due_date">Tenggat <span class="muted">(opsional)</span></label><input class="input @error('due_date') is-err @enderror" id="due_date" name="due_date" type="date" value="{{ old('due_date', $job->due_date?->format('Y-m-d')) }}"><x-field-error name="due_date"/></div>
    </div>
    <div class="row">
        <div class="field"><label for="assignee_id">PIC</label><select class="input" id="assignee_id" name="assignee_id"><option value="">Belum ada</option>
            @foreach($users as $u)<option value="{{ $u->id }}" @selected((int) old('assignee_id', $job->assignee_id) === $u->id)>{{ $u->name }}</option>@endforeach</select></div>
        <div class="field"><label for="site_id">Site <span class="muted">(opsional)</span></label><select class="input" id="site_id" name="site_id"><option value="">Tanpa site</option>
            @foreach($sites as $s)<option value="{{ $s->id }}" @selected((int) old('site_id', $job->site_id) === $s->id)>{{ $s->code }} ({{ $s->name }})</option>@endforeach</select></div>
    </div>
    <div class="field"><label for="device_id">Perangkat terkait <span class="muted">(opsional)</span></label><select class="input" id="device_id" name="device_id"><option value="">Tidak ada</option>
        @foreach($devices as $d)<option value="{{ $d->id }}" @selected((int) old('device_id', $job->device_id) === $d->id)>{{ $d->name }} ({{ $d->host }})</option>@endforeach</select></div>
    <div class="form-foot"><a class="btn" href="{{ $editing ? route('kerja.jobs.show', $job) : route('kerja.dashboard') }}">Batal</a><button class="btn primary">{{ $editing ? 'Simpan perubahan' : 'Simpan job' }}</button></div>
</form>
@endsection
