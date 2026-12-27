@extends('layouts.app')
@section('title', 'Rak')
@section('content')
@include('racks._nav')
@php($can = auth()->user()->can('manage-devices'))
<div class="kpis">
    <div class="kpi"><div class="lbl">Rak</div><div class="val">{{ $racks->count() }}</div></div>
    <div class="kpi"><div class="lbl">Perangkat di rak</div><div class="val">{{ $racks->sum('devices') }}</div></div>
    <div class="kpi"><div class="lbl">Item pasif</div><div class="val">{{ $racks->sum('items') }}</div><div class="note">patch panel, PDU, tray</div></div>
    <a class="kpi" href="{{ route('cables.index') }}"><div class="lbl">Kabel terpasang</div><div class="val">{{ $cables }}</div></a>
</div>
<section class="card"><div class="hd"><h2>Semua rak</h2>
    @if($can)<span class="hd-actions"><a class="btn sm primary" href="{{ route('racks.index', ['tambah' => 1]) }}" data-modal-open="rack-modal"><x-icon name="plus"/>Tambah rak</a></span>@endif</div>
    <div class="bd flush">
    @if($racks->isEmpty())
        <div class="empty">Belum ada rak. Klik <b>Tambah rak</b>, lalu pasang perangkat dan patch panel di dalamnya.</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Rak</th><th>Site</th><th>Lokasi</th><th>Terisi (depan)</th><th class="num">Perangkat</th><th class="num">Item</th>@if($can)<th></th>@endif</tr></thead>
        <tbody>@foreach($racks as $r)
            @php($pct = $r->u_height ? min(100, $r->used_front / $r->u_height * 100) : 0)
            <tr><td class="name"><a href="{{ route('racks.show', $r->id) }}">{{ $r->name }}</a><small>{{ $r->u_height }}U{{ $r->note ? ', ' . $r->note : '' }}</small></td>
                <td>{{ $r->site ?? '' }}</td><td>{{ $r->location }}</td>
                <td style="min-width:150px"><div class="bar {{ $pct >= 90 ? 'crit' : ($pct >= 75 ? 'warn' : '') }}"><span style="width:{{ max(1, $pct) }}%"></span></div><small class="muted">{{ $r->used_front }} dari {{ $r->u_height }}U</small></td>
                <td class="num">{{ $r->devices }}</td><td class="num">{{ $r->items }}</td>
                @if($can)<td class="right"><a class="btn sm" href="{{ route('racks.index', ['ubah' => $r->id]) }}" aria-label="Ubah rak {{ $r->name }}"><x-icon name="edit"/></a></td>@endif</tr>
        @endforeach</tbody>
    </table></div>
    @endif
    </div>
</section>
@if($can)
<x-modal id="rack-modal" :title="$edit ? 'Ubah rak ' . $edit->name : 'Tambah rak'" :open="(bool) ($edit || request('tambah') || $errors->any())" :close="route('racks.index')">
    <form method="post" action="{{ $edit ? route('racks.update', $edit->id) : route('racks.store') }}" class="form">@csrf @if($edit) @method('PUT') @endif
        <div class="row">
            <div class="field"><label for="rname">Nama rak</label><input class="input @error('name') is-err @enderror" id="rname" name="name" maxlength="64" value="{{ old('name', $edit?->name) }}" placeholder="mis. RAK SERVER 1" required><x-field-error name="name"/></div>
            <div class="field"><label for="ru">Tinggi</label><input class="input @error('u_height') is-err @enderror" type="number" min="1" max="60" id="ru" name="u_height" value="{{ old('u_height', $edit?->u_height ?? 42) }}" required><x-field-error name="u_height"/></div>
        </div>
        <div class="row">
            <div class="field"><label for="rsite">Site</label><select class="input" id="rsite" name="site_id"><option value="">tidak ada</option>@foreach($sites as $st)<option value="{{ $st->id }}" @selected((int) old('site_id', $edit?->site_id) === $st->id)>{{ $st->code }}</option>@endforeach</select></div>
            <div class="field"><label for="rloc">Lokasi</label><input class="input" id="rloc" name="location" maxlength="128" value="{{ old('location', $edit?->location) }}" placeholder="mis. Ruang server Office CH 13"></div>
        </div>
        <div class="field"><label for="rnote">Catatan</label><input class="input" id="rnote" name="note" maxlength="255" value="{{ old('note', $edit?->note) }}"></div>
        <div class="form-foot"><a class="btn" href="{{ route('racks.index') }}" data-modal-cancel>Batal</a><button class="btn primary">{{ $edit ? 'Simpan' : 'Tambah rak' }}</button></div>
    </form>
    @if($edit)
    <form method="post" action="{{ route('racks.destroy', $edit->id) }}" data-confirm="Hapus rak {{ $edit->name }}? Perangkat tetap ada, item pasif dan kabelnya ikut terhapus." style="margin-top:12px">@csrf @method('DELETE')<button class="btn danger sm"><x-icon name="trash"/>Hapus rak</button></form>
    @endif
</x-modal>
@endif
@endsection
