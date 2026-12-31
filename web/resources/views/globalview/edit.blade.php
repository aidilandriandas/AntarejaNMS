@extends('layouts.app')
@section('title', 'Atur Global view')
@section('content')
<div class="page-head">
    <div><h1>Atur Global view</h1><p>Pilih perangkat untuk ubin ping dan uptime, dan port untuk grafik bandwidth. Berlaku untuk semua yang membuka Global view.</p></div>
    <a class="btn" href="{{ route('globalview') }}"><x-icon name="monitor"/>Buka Global view</a>
</div>
<form method="post" action="{{ route('globalview.update') }}">@csrf @method('PUT')
<section class="card"><div class="hd"><h2>Link ISP</h2></div><div class="bd">
    <label class="check"><input type="hidden" name="isp" value="0"><input type="checkbox" name="isp" value="1" @checked($c['isp'])>
        <span>Tampilkan grafik tiap link ISP dan total bandwidth semua ISP, plus ping WAN-nya bila daftar ping di bawah kosong</span></label>
    <p class="muted" style="margin-top:8px">
        @if($isps->isEmpty())Belum ada link ISP. Tambahkan di <a href="{{ route('isp.manage') }}">Laporan, SLA link ISP, Atur</a> dengan memilih port router ke ISP dan perangkat ping-nya.
        @else Link ISP terdaftar: {{ $isps->pluck('name')->implode(', ') }}. Ubah di <a href="{{ route('isp.manage') }}">SLA link ISP</a>.@endif
    </p>
</div></section>

<section class="card"><div class="hd"><h2>Ubin ping</h2></div><div class="bd">
    <div class="field"><label for="ping">Perangkat yang ditampilkan waktu respons ping-nya (maks {{ \App\Http\Controllers\GlobalViewController::MAX_TILES }})</label>
    <div class="chips" data-chips="ping" aria-live="polite"></div>
    <select class="input" id="ping" name="ping[]" multiple size="10" style="height:auto">
        @foreach($devices->whereNotIn('id', $targets->pluck('id')) as $d)<option value="{{ $d->id }}" @selected(in_array($d->id, $c['ping'], true))>{{ $d->name }} ({{ $d->host }})</option>@endforeach
    </select>
    <p class="muted">Klik untuk memilih, tahan Ctrl untuk memilih beberapa. Untuk menghapus, tekan <b>Hapus</b> pada nama di atas daftar, lalu Simpan. Contoh isi: gateway WAN, server penting, NVR.</p>
    <x-field-error name="ping"/></div>
    <label class="check"><input type="hidden" name="ping_isp" value="0"><input type="checkbox" name="ping_isp" value="1" @checked($c['ping_isp'])>
        <span>Bila daftar di atas kosong, tampilkan ping WAN dari link ISP. Matikan untuk menyembunyikan panel ping.</span></label>
    @if($c['auto'])<p class="muted">Saat ini panel ping menampilkan otomatis dari link ISP: {{ $devices->whereIn('id', $c['auto'])->pluck('name')->implode(', ') }}.</p>@endif
    @if($targets->isNotEmpty())
    <h3 style="margin:var(--space-lg) 0 var(--space-2xs)">Target ping yang sudah dibuat</h3>
    <p class="muted">Hanya di-ping, tanpa SNMP, dan tidak tampil di daftar Perangkat. Centang <b>Tampil di ubin</b> supaya muncul di panel Ping WAN, atau <b>Hapus</b> untuk membuangnya, lalu Simpan.</p>
    <div class="table-wrap"><table class="t"><thead><tr><th>Nama</th><th>IP</th><th>Ping</th><th>Tampil di ubin</th><th>Hapus</th></tr></thead><tbody>
    @foreach($targets as $t)
        <tr><td>{{ $t->name }}</td><td class="mono">{{ $t->host }}</td>
            <td>{{ $t->status === 'down' ? 'DOWN' : ($t->last_rtt_ms !== null ? number_format($t->last_rtt_ms, 2, ',', '.').' ms' : 'belum ada') }}</td>
            <td><label class="check"><input type="checkbox" name="ping[]" value="{{ $t->id }}" @checked(in_array($t->id, $c['ping'], true)) aria-label="Tampilkan {{ $t->name }} di ubin ping"><span>Tampil</span></label></td>
            <td><label class="check"><input type="checkbox" name="drop[]" value="{{ $t->id }}" aria-label="Hapus {{ $t->name }}"><span>Hapus</span></label></td></tr>
    @endforeach
    </tbody></table></div>
    @endif
    <h3 style="margin:var(--space-lg) 0 var(--space-2xs)">Tambah target ping baru</h3>
    <p class="muted">Untuk alamat yang belum terdaftar sebagai perangkat, misalnya IP gateway ISP (lihat di FortiGate: Network, Interfaces, atau Static Routes). Hanya di-ping, tanpa SNMP, dan tidak dicampur ke daftar Perangkat. Pilih FortiGate sebagai <b>Lewat perangkat</b> supaya saat FortiGate down, gateway ISP tidak ikut membuat alarm terpisah.</p>
    <div class="table-wrap"><table class="t"><thead><tr><th>Nama</th><th>IP atau host</th><th>Lewat perangkat (induk)</th></tr></thead><tbody data-rows>
    @foreach(range(0, 2) as $n)
        <tr data-row>
            <td><input class="input" name="new[{{ $n }}][name]" maxlength="255" value="{{ old("new.$n.name") }}" placeholder="mis. GW ISP METRO" aria-label="Nama target {{ $n + 1 }}"></td>
            <td><input class="input mono" name="new[{{ $n }}][host]" maxlength="255" value="{{ old("new.$n.host") }}" placeholder="mis. 103.88.153.250" aria-label="IP target {{ $n + 1 }}"><x-field-error name="new.{{ $n }}.host"/></td>
            <td><select class="input" name="new[{{ $n }}][parent]" data-keep aria-label="Induk target {{ $n + 1 }}"><option value="">Tidak ada</option>
                @foreach($devices as $d)<option value="{{ $d->id }}" @selected((int) old("new.$n.parent", $fortiId) === $d->id)>{{ $d->name }}</option>@endforeach</select></td>
        </tr>
    @endforeach
    </tbody></table></div>
    <button type="button" class="btn sm" data-add-row data-max="10"><x-icon name="plus"/>Tambah baris</button>
</div></section>

<section class="card"><div class="hd"><h2>Ubin uptime</h2></div><div class="bd">
    <div class="field"><label for="uptime">Perangkat yang ditampilkan lama hidupnya sejak terakhir restart (dibaca lewat SNMP)</label>
    <div class="chips" data-chips="uptime" aria-live="polite"></div>
    <select class="input" id="uptime" name="uptime[]" multiple size="8" style="height:auto">
        @foreach($devices as $d)<option value="{{ $d->id }}" @selected(in_array($d->id, $c['uptime'], true))>{{ $d->name }} ({{ $d->host }})</option>@endforeach
    </select>
    <p class="muted">Kosongkan untuk menyembunyikan panel uptime.</p>
    <x-field-error name="uptime"/></div>
</div></section>

<section class="card"><div class="hd"><h2>Grafik port tambahan</h2></div><div class="bd">
    <p class="muted">Untuk uplink antar site, WiFi pengguna, atau port lain yang ingin dipantau trafiknya. Judul boleh kosong.</p>
    @php($rows = array_pad($c['ports'], count($c['ports']) + 2, null))
    <div class="table-wrap"><table class="t"><thead><tr><th>Port</th><th>Judul grafik</th></tr></thead><tbody data-rows>
    @foreach(array_slice($rows, 0, \App\Http\Controllers\GlobalViewController::MAX_PORTS) as $n => $r)
        <tr data-row>
            <td><select class="input" name="ports[{{ $n }}][port]" aria-label="Port {{ $n + 1 }}"><option value="">Tidak dipakai</option>
                @foreach($ports as $dev => $list)<optgroup label="{{ $dev }}">
                    @foreach($list as $p)<option value="{{ $p->device_id }}:{{ $p->if_index }}" @selected($r && $r['d'] === (int) $p->device_id && $r['i'] === (int) $p->if_index)>{{ $dev }}, {{ $p->name }}{{ $p->alias ? ' ('.$p->alias.')' : '' }}</option>@endforeach
                </optgroup>@endforeach
            </select></td>
            <td><input class="input" name="ports[{{ $n }}][label]" maxlength="60" value="{{ $r['label'] ?? '' }}" placeholder="mis. UPLINK PIK ke BGE" aria-label="Judul grafik {{ $n + 1 }}"></td>
        </tr>
    @endforeach
    </tbody></table></div>
    <button type="button" class="btn sm" data-add-row data-max="{{ \App\Http\Controllers\GlobalViewController::MAX_PORTS }}"><x-icon name="plus"/>Tambah baris</button>
    <p class="muted">Hanya port yang sedang up atau punya deskripsi yang muncul di daftar. Maksimal {{ \App\Http\Controllers\GlobalViewController::MAX_PORTS }} grafik.</p>
</div></section>
<div class="form-foot"><a class="btn" href="{{ route('globalview') }}">Batal</a><button class="btn primary">Simpan</button></div>
</form>
@endsection
