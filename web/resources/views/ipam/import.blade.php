@extends('layouts.app')
@section('title', 'Impor Excel IPAM')
@section('content')
@php($kinds = \App\Services\IpamImport::KINDS)
@include('ipam._nav')
<div class="grid g-main">
    <div class="stack">
    @if($plan)
        <section class="card"><div class="hd"><h2>Pratinjau {{ $fileName }}</h2><span class="sub">belum disimpan</span></div><div class="bd">
            <div class="kpis" style="margin-bottom:var(--space-md)">
                <div class="kpi"><div class="lbl">Subnet</div><div class="val">{{ array_sum($plan['subnets']) }}</div><div class="note">{{ $plan['subnets']['new'] }} baru, {{ $plan['subnets']['update'] }} berubah, {{ $plan['subnets']['same'] }} sama</div></div>
                <div class="kpi"><div class="lbl">Range peruntukan</div><div class="val">{{ $plan['ranges'] }}</div><div class="note">menggantikan range subnet yang sama</div></div>
                <div class="kpi"><div class="lbl">Catatan IP</div><div class="val">{{ $plan['records']['new'] + $plan['records']['update'] + $plan['records']['same'] }}</div><div class="note">{{ $plan['records']['new'] }} baru, {{ $plan['records']['update'] }} berubah, {{ $plan['records']['same'] }} sama</div></div>
                <div class="kpi {{ $plan['records']['delete'] ? 'warn' : '' }}"><div class="lbl">Dihapus</div><div class="val">{{ $plan['records']['delete'] }}</div><div class="note">catatan impor lama yang tidak ada di berkas</div></div>
            </div>
            <dl class="facts">
                <dt>Sheet terbaca</dt><dd>@foreach($plan['sheets'] as $sh => $n){{ $sh }} ({{ $n }}){{ $loop->last ? '' : ', ' }}@endforeach</dd>
                <dt>Jenis perangkat</dt><dd>@foreach($plan['kinds'] as $k => $n){{ $kinds[$k] ?? $k }} {{ $n }}{{ $loop->last ? '' : ', ' }}@endforeach</dd>
                <dt>Tidak dibaca</dt><dd>Kolom user, password, dan SSID; sheet Dashboard, Daftar IP, Peta IP, Aturan IP, dan Data (isinya turunan dari sheet lain)</dd>
            </dl>
            @if($plan['outside'])
                <p class="alert warn" style="margin-top:var(--space-md)"><x-icon name="alert"/><span>{{ array_sum($plan['outside']) }} IP tidak masuk subnet mana pun: @foreach($plan['outside'] as $net => $n){{ $net }} ({{ $n }} IP){{ $loop->last ? '' : ', ' }}@endforeach. Tetap diimpor; tambahkan subnetnya di Mapping VLAN atau di tab Subnet supaya pemakaiannya ikut terhitung.</span></p>
            @endif
            @if($plan['skipped'])
                <h3 style="margin:var(--space-md) 0 var(--space-xs);font-size:14px">Baris yang dilewati</h3>
                <ul class="plain-list">
                @foreach($plan['skipped'] as $s)
                    <li>{{ $s['sheet'] }}: {{ count($s['rows']) }} baris, {{ $s['why'] }} <span class="muted">(baris {{ implode(', ', array_slice($s['rows'], 0, 8)) }}{{ count($s['rows']) > 8 ? ' dan lainnya' : '' }})</span></li>
                @endforeach
                </ul>
            @endif
            @if($plan['warnings'])
                <h3 style="margin:var(--space-md) 0 var(--space-xs);font-size:14px">Perlu dicek</h3>
                <ul class="plain-list">@foreach(array_slice($plan['warnings'], 0, 30) as $w)<li>{{ $w }}</li>@endforeach</ul>
                @if(count($plan['warnings']) > 30)<p class="muted">dan {{ count($plan['warnings']) - 30 }} lainnya</p>@endif
            @endif
            <div class="form-foot" style="margin-top:var(--space-md)">
                <form method="post" action="{{ route('ipam.import.apply') }}" class="inline-form">@csrf<button class="btn primary"><x-icon name="check"/>Simpan ke IPAM</button></form>
                <form method="post" action="{{ route('ipam.import.cancel') }}" class="inline-form">@csrf<button class="btn">Batal</button></form>
            </div>
        </div></section>
    @endif
        <section class="card"><div class="hd"><h2>Unggah Excel mapping IP</h2></div><div class="bd">
            <form method="post" action="{{ route('ipam.import.preview') }}" enctype="multipart/form-data" class="form">
                @csrf
                <div class="field"><label for="file">Berkas .xlsx</label><input class="input @error('file') is-err @enderror" type="file" id="file" name="file" accept=".xlsx" required><x-field-error name="file"/></div>
                <label class="check"><input type="checkbox" name="sync" value="1" @checked($sync)><span>Samakan dengan berkas
                    <small>Catatan IP hasil impor sebelumnya yang sudah tidak ada di berkas ikut dihapus. Catatan yang diisi manual di web tidak tersentuh.</small></span></label>
                <div class="form-foot"><button class="btn primary"><x-icon name="upload"/>Baca dan pratinjau</button></div>
            </form>
            <p class="muted" style="font-size:12.5px;margin:12px 0 0">Belum ada yang disimpan sampai kamu menekan <b>Simpan ke IPAM</b> di pratinjau. Berkasnya sendiri tidak disimpan di server.</p>
        </div></section>
    </div>
    <div class="stack">
        <section class="card"><div class="hd"><h2>Isi Excel yang dikenali</h2></div><div class="bd" style="font-size:13.5px">
            <p style="margin-top:0"><b>Sheet dengan kolom Network</b> (mis. Mapping VLAN) jadi subnet. Kolom yang dipakai: Interface, VLAN ID, Nama VLAN, Network, Gateway, Range IP atau IP Awal dan IP Akhir, Peruntukan, Keterangan. Baris tanpa No dianggap lanjutan VLAN di atasnya, baris tanpa Network jadi range tambahan subnet di atasnya.</p>
            <p><b>Sheet perangkat</b> (Switch, AP, PTMP &amp; PTP, Router, Server, CCTV &amp; NVR, Kamera, IP Publik, atau nama lain) jadi catatan IP. Baris judul harus punya kolom yang diawali kata <i>Nama</i> dan <i>IP</i>, mis. Nama Switch dan IP Manajemen; kolom MAC, Merk / Model, Lokasi atau Area, dan Keterangan ikut dibaca bila ada. Satu sheet boleh berisi beberapa tabel, mis. Server dan VM.</p>
            <p>Baris tanpa nama dan tanpa MAC dilewati supaya baris IP yang baru disiapkan tidak tercatat sebagai terpakai.</p>
            <p style="margin-bottom:0">Kolom user dan password tidak pernah dibaca. Nilai sel berumus diambil dari hasil terakhir yang disimpan Excel, jadi simpan dulu berkasnya di Excel sebelum diunggah.</p>
        </div></section>
        <section class="card"><div class="hd"><h2>Catatan saat ini</h2></div><div class="bd">
            <dl class="facts"><dt>Dari impor Excel</dt><dd>{{ $records['excel'] ?? 0 }} IP</dd><dt>Diisi manual</dt><dd>{{ $records['manual'] ?? 0 }} IP</dd><dt>Dari daftar perangkat</dt><dd>{{ $records['device'] ?? 0 }} IP</dd></dl>
        </div></section>
    </div>
</div>
@endsection
