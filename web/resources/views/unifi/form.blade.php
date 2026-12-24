@extends('layouts.app')
@php($editing = $c->exists)
@section('title', $editing ? 'Ubah controller' : 'Tambah controller')
@section('content')
<div class="crumbs"><a href="{{ route('unifi.index') }}">UniFi</a> / {{ $editing ? $c->name : 'Tambah controller' }}</div>
<div class="page-head"><div><h1>{{ $editing ? 'Ubah UniFi Controller' : 'Tambah UniFi Controller' }}</h1>
    <p>ANTAREJA login ke controller lalu membaca daftar perangkat tiap menit. Hanya membaca, tidak ada perintah yang dikirim ke controller atau perangkat.</p></div></div>

<form method="post" action="{{ $editing ? route('unifi.update', $c) : route('unifi.store') }}" class="form" style="max-width:760px">@csrf @if($editing) @method('PUT') @endif
    <div class="row">
        <div class="field"><label for="name">Nama</label><input class="input @error('name') is-err @enderror" id="name" name="name" value="{{ old('name', $c->name) }}" maxlength="100" required placeholder="mis. UniFi Kantor Site"><x-field-error name="name"/></div>
        <div class="field"><label for="site">Site di controller</label><input class="input mono @error('site') is-err @enderror" id="site" name="site" value="{{ old('site', $c->site) }}" maxlength="64" required>
            <div class="hint">Biasanya <code>default</code>. Lihat di alamat browser saat membuka controller: bagian setelah <code>/site/</code>.</div><x-field-error name="site"/></div>
    </div>
    <div class="field"><label for="url">Alamat controller</label><input class="input mono @error('url') is-err @enderror" id="url" name="url" value="{{ old('url', $c->url) }}" maxlength="255" required placeholder="https://10.17.0.20:8443">
        <div class="hint">Software UniFi Network biasanya port <code>8443</code>. UDM, UDR, atau Cloud Key Gen2 cukup <code>https://alamat-ip</code>. Jenisnya dikenali otomatis.</div><x-field-error name="url"/></div>

    <div class="section-title">Akun untuk ANTAREJA</div>
    <div class="alert info"><div>Buat akun lokal baru di controller dengan peran <strong>View Only</strong>, tanpa MFA. Jangan pakai akun admin. Password disimpan terenkripsi di ANTAREJA dan tidak pernah ditampilkan lagi.</div></div>
    <div class="row">
        <div class="field"><label for="username">Username</label><input class="input @error('username') is-err @enderror" id="username" name="username" value="{{ old('username', $c->username) }}" maxlength="128" required autocomplete="off"><x-field-error name="username"/></div>
        <div class="field"><label for="password">Password</label><input class="input @error('password') is-err @enderror" id="password" name="password" type="password" maxlength="256" autocomplete="new-password" @if(! $editing) required @endif placeholder="{{ $editing && $c->password_enc ? '•••••• (tersimpan, kosongkan bila tetap)' : '' }}"><x-field-error name="password"/></div>
    </div>
    <label class="check"><input type="checkbox" name="verify_tls" value="1" @checked(old('verify_tls', $c->verify_tls))><span>Periksa sertifikat HTTPS<small>Biarkan mati bila controller memakai sertifikat bawaannya (self-signed), seperti kebanyakan controller.</small></span></label>

    <div class="section-title">Perangkat UniFi</div>
    <div class="row">
        <label class="check"><input type="checkbox" name="auto_add" value="1" @checked(old('auto_add', $c->auto_add))><span>Tambahkan otomatis ke ANTAREJA<small>Perangkat UniFi yang IP-nya belum terdaftar dibuat sebagai perangkat baru (ping, plus SNMP bila community di bawah diisi), supaya ikut problem, notifikasi, dan maintenance. Yang IP-nya sudah terdaftar cukup ditautkan.</small></span></label>
        <div class="field"><label for="site_id">Site ANTAREJA untuk perangkat baru</label><select class="input" id="site_id" name="site_id"><option value="">Tanpa site</option>
            @foreach($sites as $s)<option value="{{ $s->id }}" @selected((int) old('site_id', $c->site_id) === $s->id)>{{ $s->code }}, {{ $s->name }}</option>@endforeach</select></div>
    </div>
    <div class="row">
        <div class="field"><label for="device_id">Perangkat untuk problem site <span class="muted">(opsional)</span></label><select class="input" id="device_id" name="device_id"><option value="">Otomatis</option>
            @foreach($devices as $d)<option value="{{ $d->id }}" @selected((int) old('device_id', $c->device_id) === $d->id)>{{ $d->name }}, {{ $d->host }}</option>@endforeach</select>
            <div class="hint">Problem kesehatan site (WAN, LAN, WLAN, internet, VPN) dan update firmware dicatat di perangkat ini. Otomatis: perangkat dengan IP sama dengan alamat controller, lalu gateway UniFi.</div><x-field-error name="device_id"/></div>
    </div>
    <div class="row">
        <div class="field"><label for="snmp_community">Community SNMP <span class="muted">(opsional)</span></label>
            <input class="input @error('snmp_community') is-err @enderror" id="snmp_community" name="snmp_community" type="password" maxlength="128" autocomplete="off" placeholder="{{ $c->snmp_community_enc ? '•••••• (tersimpan, kosongkan bila tetap)' : 'mis. antareja-ro' }}">
            <div class="hint">Sama dengan community SNMP v1/v2c yang diaktifkan di Settings controller. Perangkat yang ditambahkan otomatis langsung memakai SNMP v2c dengan community ini. Kosong = ping saja.</div><x-field-error name="snmp_community"/></div>
        @if($editing)
        <div class="stack-sm">
            <label class="check"><input type="checkbox" name="snmp_apply" value="1" @checked(old('snmp_apply', true))><span>Terapkan juga ke perangkat UniFi yang sudah ada<small>Perangkat dari controller ini yang belum memakai SNMP dinyalakan SNMP v2c-nya. Yang sudah diatur SNMP-nya tidak diubah.</small></span></label>
            @if($c->snmp_community_enc)<label class="check"><input type="checkbox" name="snmp_clear" value="1"><span>Hapus community tersimpan<small>Perangkat baru kembali ping saja. Perangkat yang sudah memakai SNMP tidak diubah.</small></span></label>@endif
        </div>
        @endif
    </div>
    <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $c->enabled))><span>Aktif</span></label>

    <div class="form-foot">
        <a class="btn" href="{{ route('unifi.index') }}">Batal</a><button class="btn primary">Simpan</button>
    </div>
</form>
@if($editing)
<form method="post" action="{{ route('unifi.destroy', $c) }}" data-confirm="Hapus controller {{ $c->name }}? Perangkat yang sudah ditambahkan ke ANTAREJA tetap ada." style="margin-top:var(--space-lg)">@csrf @method('DELETE')<button class="btn danger"><x-icon name="trash"/>Hapus controller</button></form>
@endif
@endsection
