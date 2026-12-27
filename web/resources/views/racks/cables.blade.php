@extends('layouts.app')
@section('title', 'Kabel')
@section('content')
@include('racks._nav')
@php($can = auth()->user()->can('manage-devices'))
@php($T = \App\Services\Cabling::TYPES)
@php($S = \App\Services\Cabling::STATUS)
<section class="card"><div class="hd"><h2>Kabel</h2><span class="sub">{{ $cables->total() }}</span>
    @if($can)<span class="hd-actions"><a class="btn sm primary" href="{{ route('cables.index', ['tambah' => 1]) }}" data-modal-open="cable-modal"><x-icon name="plus"/>Catat kabel</a></span>@endif</div>
    <form class="filters" method="get">
        <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Label, perangkat, patch panel" aria-label="Cari kabel">
        <select class="input" name="jenis" aria-label="Jenis"><option value="">Semua jenis</option>@foreach($T as $k => $v)<option value="{{ $k }}" @selected(($f['jenis'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        <select class="input" name="status" aria-label="Status"><option value="">Semua status</option>@foreach($S as $k => $v)<option value="{{ $k }}" @selected(($f['status'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
        @if(! empty($f['perangkat']))<input type="hidden" name="perangkat" value="{{ $f['perangkat'] }}">@endif
        <button class="btn sm">Terapkan</button>
        @if(array_filter($f))<a class="btn sm" href="{{ route('cables.index') }}">Hapus filter</a>@endif
    </form>
    <div class="bd flush">
    @if($cables->isEmpty())
        <div class="empty">@if(array_filter($f))Tidak ada kabel yang cocok.@else Belum ada kabel tercatat. Klik <b>Catat kabel</b>. Untuk jalur lewat patch panel, catat kabel depan dan kabel belakang di nomor port patch panel yang sama.@endif</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Kabel</th><th>Ujung A</th><th>Ujung B</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach($cables as $c)@include('racks._cable_row')@endforeach</tbody>
    </table></div>
    @endif
    </div>
    @include('partials.pager', ['p' => $cables])
</section>

@if($can)
@php($e = $edit)
@php($endVal = fn ($side) => $e ? ($e->{$side . '_device_id'} ? 'd:' . $e->{$side . '_device_id'} : 'i:' . $e->{$side . '_item_id'}) : ($side === 'a' ? ($prefill['a'] ?? '') : ''))
<x-modal id="cable-modal" :title="$e ? 'Ubah kabel ' . ($e->label ?: '#' . $e->id) : 'Catat kabel'" :open="(bool) ($e || request('tambah') || $errors->any())" :close="route('cables.index')">
    <form method="post" action="{{ $e ? route('cables.update', $e->id) : route('cables.store') }}" class="form">@csrf @if($e) @method('PUT') @endif
        @foreach(['a' => 'Ujung A', 'b' => 'Ujung B'] as $side => $lbl)
        <div class="row">
            <div class="field"><label for="c_{{ $side }}">{{ $lbl }}</label><select class="input @error($side) is-err @enderror" id="c_{{ $side }}" name="{{ $side }}" required>
                <option value="">pilih</option>
                <optgroup label="Perangkat">@foreach($opts['devices'] as $d)<option value="d:{{ $d->id }}" @selected(old($side, $endVal($side)) === 'd:' . $d->id)>{{ $d->name }} ({{ $d->host }})</option>@endforeach</optgroup>
                @if($opts['items']->isNotEmpty())<optgroup label="Item rak">@foreach($opts['items'] as $i)<option value="i:{{ $i->id }}" @selected(old($side, $endVal($side)) === 'i:' . $i->id)>{{ $i->name }}, {{ $i->rack }}{{ $i->site ? ' ' . $i->site : '' }}{{ $i->ports ? ' (' . $i->ports . ' port)' : '' }}</option>@endforeach</optgroup>@endif
            </select><x-field-error :name="$side"/></div>
            <div class="field"><label for="c_{{ $side }}p">Port</label><input class="input mono @error($side . '_port') is-err @enderror" id="c_{{ $side }}p" name="{{ $side }}_port" maxlength="64" value="{{ old($side . '_port', $e?->{$side . '_port'} ?? ($side === 'a' ? ($prefill['a_port'] ?? '') : '')) }}" placeholder="mis. ether5 atau 12" required><x-field-error :name="$side . '_port'"/></div>
        </div>
        @endforeach
        <div class="row r3">
            <div class="field"><label for="c_label">Label kabel</label><input class="input mono" id="c_label" name="label" maxlength="32" value="{{ old('label', $e?->label) }}" placeholder="mis. C-0012"></div>
            <div class="field"><label for="c_type">Jenis</label><select class="input" id="c_type" name="type">@foreach($T as $k => $v)<option value="{{ $k }}" @selected(old('type', $e?->type ?? 'cat6') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="field"><label for="c_status">Status</label><select class="input" id="c_status" name="status">@foreach($S as $k => $v)<option value="{{ $k }}" @selected(old('status', $e?->status ?? 'connected') === $k)>{{ $v }}</option>@endforeach</select></div>
        </div>
        <div class="row r3">
            <div class="field"><label for="c_color">Warna</label><input class="input" id="c_color" name="color" maxlength="24" value="{{ old('color', $e?->color) }}" placeholder="mis. biru"></div>
            <div class="field"><label for="c_len">Panjang (m)</label><input class="input" type="number" step="0.1" min="0.1" id="c_len" name="length_m" value="{{ old('length_m', $e?->length_m) }}"></div>
            <div class="field"><label for="c_note">Catatan</label><input class="input" id="c_note" name="note" maxlength="255" value="{{ old('note', $e?->note) }}"></div>
        </div>
        <div class="form-foot"><a class="btn" href="{{ route('cables.index') }}" data-modal-cancel>Batal</a><button class="btn primary">{{ $e ? 'Simpan' : 'Catat kabel' }}</button></div>
    </form>
    <p class="muted" style="font-size:12px;margin:10px 0 0">Port perangkat ditulis sesuai nama interface (mis. ether5, Gi0/1, port15). Port patch panel ditulis nomornya. Satu port patch panel boleh punya dua kabel: depan dan belakang.</p>
</x-modal>
@endif
@endsection
