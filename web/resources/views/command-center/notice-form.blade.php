@extends('layouts.app')
@php($editing = $n->exists)
@section('title', $editing ? 'Ubah info' : 'Tambah info')
@section('content')
<div class="page-head"><div>
    <div class="crumbs"><a href="{{ route('cc') }}">Command Center</a> / <a href="{{ route('cc.notices.index') }}">Info operasional</a> / {{ $editing ? 'Ubah' : 'Tambah' }}</div>
    <h1>{{ $editing ? 'Ubah info' : 'Tambah info' }}</h1></div></div>

<form method="post" action="{{ $editing ? route('cc.notices.update', $n) : route('cc.notices.store') }}" class="form" style="max-width:720px">@csrf @if($editing) @method('PUT') @endif
    <div class="row">
        <div class="field"><label for="kind">Jenis</label><select class="input" id="kind" name="kind">
            @foreach(\App\Models\CcNotice::KINDS as $k => [$l])<option value="{{ $k }}" @selected(old('kind', $n->kind) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="level">Tingkat</label><select class="input" id="level" name="level">
            @foreach(\App\Models\CcNotice::LEVELS as $k => [$l])<option value="{{ $k }}" @selected(old('level', $n->level) === $k)>{{ $l }}</option>@endforeach</select>
            <div class="hint">Bahaya tampil merah dan paling atas.</div></div>
    </div>
    <div class="field"><label for="title">Judul</label><input class="input @error('title') is-err @enderror" id="title" name="title" value="{{ old('title', $n->title) }}" maxlength="160" required placeholder="mis. Peledakan Pit 3 blok B, radius aman 500 m">
        <x-field-error name="title"/></div>
    <div class="field"><label for="detail">Rincian <span class="muted">(opsional)</span></label><textarea class="input" id="detail" name="detail" rows="3" maxlength="2000" placeholder="mis. Jalan hauling KM 12 ditutup, unit menunggu di pos 4. Hubungi pengawas lewat radio kanal 3.">{{ old('detail', $n->detail) }}</textarea></div>
    <div class="field"><label for="site_id">Area <span class="muted">(opsional)</span></label><select class="input" id="site_id" name="site_id"><option value="">Semua area</option>
        @foreach($sites as $s)<option value="{{ $s->id }}" @selected((int) old('site_id', $n->site_id) === $s->id)>{{ $s->code }} ({{ $s->name }})</option>@endforeach</select></div>
    <div class="row">
        <div class="field"><label for="starts_at">Mulai</label><input class="input @error('starts_at') is-err @enderror" id="starts_at" name="starts_at" type="datetime-local" value="{{ old('starts_at', $n->starts_at?->format('Y-m-d\TH:i')) }}" required><x-field-error name="starts_at"/></div>
        <div class="field"><label for="ends_at">Selesai <span class="muted">(opsional)</span></label><input class="input @error('ends_at') is-err @enderror" id="ends_at" name="ends_at" type="datetime-local" value="{{ old('ends_at', $n->ends_at?->format('Y-m-d\TH:i')) }}"><x-field-error name="ends_at"/>
            <div class="hint">Kosongkan bila berlaku sampai diakhiri manual.</div></div>
    </div>
    <div class="form-foot"><a class="btn" href="{{ route('cc.notices.index') }}">Batal</a><button class="btn primary">{{ $editing ? 'Simpan perubahan' : 'Tampilkan di layar' }}</button></div>
</form>
@endsection
