@extends('layouts.app')
@php($editing = $link->exists)
@section('title', $editing ? 'Ubah web' : 'Tambah web')
@section('content')
<div class="page-head"><div>
    <div class="crumbs"><a href="{{ route('launcher') }}">Dashboard</a> / <a href="{{ route('launcher.links.index') }}">Atur web</a> / {{ $editing ? $link->name : 'Tambah' }}</div>
    <h1>{{ $editing ? 'Ubah web' : 'Tambah web' }}</h1>
    <p>Tombolnya tampil di Dashboard. Klik tombol langsung membuka alamat ini.</p></div></div>

<form method="post" action="{{ $editing ? route('launcher.links.update', $link) : route('launcher.links.store') }}" class="form" style="max-width:640px">@csrf @if($editing) @method('PUT') @endif
    <div class="field"><label for="name">Nama tombol</label><input class="input @error('name') is-err @enderror" id="name" name="name" value="{{ old('name', $link->name) }}" maxlength="80" required placeholder="mis. Grafana Tambang">
        <x-field-error name="name"/></div>
    <div class="field"><label for="url">Alamat web</label><input class="input mono @error('url') is-err @enderror" id="url" name="url" type="url" value="{{ old('url', $link->url) }}" maxlength="500" required placeholder="https://grafana.tambang.local">
        <x-field-error name="url"/><div class="hint">Harus diawali http:// atau https://. Boleh IP lokal, mis. http://192.168.20.50:3000</div></div>
    <div class="field"><label for="description">Keterangan <span class="muted">(opsional)</span></label><input class="input" id="description" name="description" value="{{ old('description', $link->description) }}" maxlength="200" placeholder="mis. Grafik produksi dan dispatch"></div>
    <div class="row">
        <div class="field"><label for="color">Warna</label><select class="input" id="color" name="color">
            @foreach(\App\Models\WebLink::COLORS as $k => $l)<option value="{{ $k }}" @selected(old('color', $link->color) === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="sort">Urutan</label><input class="input mono @error('sort') is-err @enderror" id="sort" name="sort" type="number" min="0" step="1" value="{{ old('sort', $link->sort) }}"><x-field-error name="sort"/></div>
    </div>
    <label class="check"><input type="checkbox" name="new_tab" value="1" @checked(old('new_tab', $link->new_tab))><span>Buka di tab baru</span></label>
    <div class="form-foot"><a class="btn" href="{{ $editing ? route('launcher.links.index') : route('launcher') }}">Batal</a><button class="btn primary">{{ $editing ? 'Simpan perubahan' : 'Tambah tombol' }}</button></div>
</form>
@endsection
