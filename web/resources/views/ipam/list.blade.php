@extends('layouts.app')
@section('title', 'Daftar IP')
@section('content')
@php($kinds = \App\Services\IpamImport::KINDS)
@php($states = \App\Services\IpamList::STATES)
@php($tone = ['ok' => 'ok', 'mac' => 'crit', 'quiet' => 'warn', 'new' => 'info'])
@include('ipam._nav')
<div class="kpis">
    @foreach($states as $k => $v)
        <a class="kpi {{ $k === 'mac' && ($counts[$k] ?? 0) ? 'crit' : ($k === 'quiet' && ($counts[$k] ?? 0) ? 'warn' : '') }}" href="{{ route('ipam.list', array_merge($f, ['state' => $k])) }}">
            <div class="lbl">{{ $v }}</div><div class="val">{{ number_format($counts[$k] ?? 0, 0, ',', '.') }}</div>
            <div class="note">{{ ['ok' => 'catatan cocok dengan yang terlihat', 'mac' => 'MAC di catatan beda dengan ARP', 'quiet' => 'tidak di ARP 7 hari dan tidak online', 'new' => 'terlihat di jaringan, belum dicatat'][$k] }}</div></a>
    @endforeach
</div>

    <section class="card"><div class="hd"><h2>Daftar IP</h2><span class="sub">{{ number_format($total, 0, ',', '.') }} alamat</span>
        <span class="hd-actions"><a class="btn sm" href="{{ route('ipam.list.csv', $f) }}"><x-icon name="download"/>Unduh CSV</a>
            @can('manage-devices')<a class="btn sm primary" href="{{ route('ipam.list', array_merge($f, ['catat' => 1])) }}" data-modal-open="catat-modal"><x-icon name="plus"/>Catat IP</a>@endcan</span></div>
        <form method="get" action="{{ route('ipam.list') }}" class="filters" style="padding:var(--space-sm) 0">
            <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Cari IP, nama, atau MAC" aria-label="Cari" style="min-width:220px">
            <select class="input" name="state" aria-label="Status" style="width:auto"><option value="">Semua status</option>@foreach($states as $k => $v)<option value="{{ $k }}" @selected(($f['state'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
            <select class="input" name="router" aria-label="Di router" style="width:auto"><option value="">Semua di router</option>@foreach(['online' => 'Online', 'waiting' => 'Waiting', 'nodhcp' => 'Online tanpa lease DHCP', 'off' => 'Tidak terhubung'] as $k => $v)<option value="{{ $k }}" @selected(($f['router'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
            <select class="input" name="kind" aria-label="Jenis" style="width:auto"><option value="">Semua jenis</option>@foreach($kinds as $k => $v)<option value="{{ $k }}" @selected(($f['kind'] ?? '') === $k)>{{ $v }}</option>@endforeach</select>
            <select class="input" name="subnet" aria-label="Subnet" style="width:auto"><option value="">Semua subnet</option>@foreach($subnets as $sn)<option value="{{ $sn->id }}" @selected((int) ($f['subnet'] ?? 0) === $sn->id)>{{ $sn->cidr }}{{ $sn->name ? ' ' . $sn->name : '' }}</option>@endforeach</select>
            <label class="check" title="Tampilkan juga IP dari ARP dan interface di luar subnet yang dicatat"><input type="checkbox" name="scope" value="semua" @checked(($f['scope'] ?? '') === 'semua')><span>Di luar subnet</span></label>
            <button class="btn sm">Terapkan</button>
            @if(array_filter($f))<a class="btn sm" href="{{ route('ipam.list') }}">Reset</a>@endif
        </form>
        <div class="bd flush">
        @if($rows->isEmpty())
            <div class="empty">@if(array_filter($f))Tidak ada IP yang cocok dengan filter.@else Belum ada catatan IP. IP perangkat yang terdaftar tercatat otomatis. Impor Excel mapping IP di tab <b>Impor Excel</b>, atau klik <b>Catat IP</b>.@endif</div>
        @else
        <div class="table-wrap"><table class="t">
            <thead><tr><th>IP</th><th>Nama</th><th>MAC</th><th>Subnet &amp; peruntukan</th><th>Catatan</th><th>Di router</th><th>Terakhir aktif</th>@can('manage-devices')<th></th>@endcan</tr></thead>
            <tbody>
            @foreach($rows as $r)
                @php($rec = $r['record'])
                <tr class="{{ $r['state'] === 'mac' ? 'is-down' : ($r['state'] === 'quiet' ? 'is-off' : '') }}">
                    <td class="mono nowrap"><a href="{{ route('ipam.search', ['q' => $r['ip']]) }}">{{ $r['ip'] }}</a></td>
                    <td class="name">{{ $r['name'] ?? 'tanpa nama' }}@if($rec && $rec->status !== 'active') <span class="badge plain {{ $rec->status === 'deprecated' ? 'warn' : 'info' }}">{{ \App\Http\Controllers\IpamController::IP_STATUS[$rec->status] ?? $rec->status }}</span>@endif
                        <small>{{ $r['kind'] ? ($kinds[$r['kind']] ?? $r['kind']) : '' }}{{ $rec?->model ? ', ' . $rec->model : '' }}{{ $rec?->location ? ', ' . $rec->location : '' }}@if($r['device'])@if($r['kind'] || $rec?->model || $rec?->location), @endif<a href="{{ route('devices.show', $r['device']->id) }}">dipantau</a>@elseif($r['iface'])@if($r['kind']), @endif interface {{ $r['iface']->name }}@endif</small></td>
                    <td class="mono nowrap" style="font-size:12.5px">{{ $r['mac'] ?? $r['arp_mac'] ?? '' }}@if($r['state'] === 'mac')<div class="txt-crit">terlihat {{ $r['arp_mac'] }}</div>@endif</td>
                    <td>@if($r['subnet'])<a class="mono" href="{{ route('ipam.show', $r['subnet']->id) }}">{{ $r['subnet']->cidr }}</a>@else<span class="muted">di luar subnet</span>@endif
                        <small>{{ $r['purpose'] }}</small></td>
                    <td><span class="badge plain {{ $tone[$r['state']] }}">{{ $states[$r['state']] }}</span></td>
                    <td class="nowrap">@include('ipam._presence', ['p' => $r['presence']])</td>
                    <td class="nowrap">{{ $r['seen'] ? \Illuminate\Support\Carbon::parse($r['seen'])->diffForHumans() : 'tidak terlihat' }}</td>
                    @can('manage-devices')<td class="right nowrap">
                        <a class="btn sm" href="{{ route('ipam.list', array_merge($f, ['ubah' => $r['ip']])) }}" aria-label="{{ $rec ? 'Ubah' : 'Catat' }} {{ $r['ip'] }}">{{ $rec ? 'Ubah' : 'Catat' }}</a>
                        @if($rec)<form method="post" action="{{ route('ipam.records.destroy', $rec->id) }}" class="inline-form" data-confirm="Hapus catatan {{ $r['ip'] }}?">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus catatan {{ $r['ip'] }}"><x-icon name="trash"/></button></form>@endif
                    </td>@endcan
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @if($pages > 1)
            <div class="pager" style="padding:var(--space-sm) var(--space-md)">
                @if($page > 1)<a class="btn sm" href="{{ route('ipam.list', array_merge($f, ['hal' => $page - 1])) }}">Sebelumnya</a>@endif
                <span class="muted">Halaman {{ $page }} dari {{ $pages }}</span>
                @if($page < $pages)<a class="btn sm" href="{{ route('ipam.list', array_merge($f, ['hal' => $page + 1])) }}">Berikutnya</a>@endif
            </div>
        @endif
        @endif
    </div></section>

<details class="card help-details" style="margin-top:var(--space-md)"><summary>Cara membaca status</summary><div>
    <p style="margin-top:0"><b>Tercatat, aktif</b>: IP ada di catatan dan terlihat di jaringan (ARP router 7 hari atau perangkatnya online di ANTAREJA).</p>
            <p><b>MAC beda</b>: MAC di catatan tidak sama dengan MAC yang dilihat router. Bisa perangkat diganti, salah catat, atau IP dipakai perangkat lain.</p>
            <p><b>Tercatat, tidak terlihat</b>: ada di catatan tapi tidak muncul 7 hari. Perangkat mati, dicabut, atau IP-nya sudah kosong. Router yang tidak dipantau SNMP juga membuat IP-nya tidak terlihat.</p>
            <p style="margin-bottom:0"><b>Belum tercatat</b>: dipakai di jaringan tapi belum ada di catatan. Klik <b>Catat</b> untuk melengkapi.</p>
</div></details>

@can('manage-devices')
@php($e = $edit)
@php($ubahIp = request('ubah'))
@php($row = $ubahIp && ! $e ? $rows->firstWhere('ip', $ubahIp) : null)
@php($seenName = $row && $row['name'] !== null && ! $row['record'] ? $row['name'] : '')
<x-modal id="catat-modal" :title="$e ? 'Ubah catatan ' . $e->ip : 'Catat IP'" :open="(bool) ($e || $ubahIp || $prefill || request('catat') || $errors->any())" :close="route('ipam.list', $f)">
            <form method="post" action="{{ route('ipam.records.store') }}" class="form">
                @csrf
                <div class="field"><label for="ip">Alamat IP</label><input class="input mono @error('ip') is-err @enderror" id="ip" name="ip" value="{{ old('ip', $e->ip ?? $ubahIp ?? $prefill) }}" placeholder="mis. 10.24.28.30" required @if($e) readonly @endif><x-field-error name="ip"/></div>
                <div class="field"><label for="name">Nama</label><input class="input" id="name" name="name" value="{{ old('name', $e->name ?? $seenName) }}" placeholder="mis. SW OFFICE CH 13"></div>
                <div class="row">
                    <div class="field"><label for="kind">Jenis</label><select class="input" id="kind" name="kind">@foreach($kinds as $k => $v)<option value="{{ $k }}" @selected(old('kind', $e->kind ?? 'lain') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="field"><label for="mac">MAC</label><input class="input mono @error('mac') is-err @enderror" id="mac" name="mac" value="{{ old('mac', $e->mac ?? ($row['arp_mac'] ?? '')) }}" placeholder="mis. 58:d6:1f:56:d8:9c"><x-field-error name="mac"/></div>
                </div>
                <div class="row">
                    <div class="field"><label for="model">Merk / model</label><input class="input" id="model" name="model" value="{{ old('model', $e->model ?? '') }}"></div>
                    <div class="field"><label for="location">Lokasi</label><input class="input" id="location" name="location" value="{{ old('location', $e->location ?? '') }}"></div>
                </div>
                <div class="row">
                    <div class="field"><label for="rstatus">Status</label><select class="input" id="rstatus" name="status">@foreach(\App\Http\Controllers\IpamController::IP_STATUS as $k => $v)<option value="{{ $k }}" @selected(old('status', $e->status ?? 'active') === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="field"><label for="note">Keterangan</label><input class="input" id="note" name="note" value="{{ old('note', $e->note ?? '') }}"></div>
                </div>
                <div class="form-foot"><a class="btn" href="{{ route('ipam.list', $f) }}" data-modal-cancel>Batal</a><button class="btn primary">{{ $e ? 'Simpan' : 'Catat' }}</button></div>
            </form>
            <p class="muted" style="font-size:12px;margin:10px 0 0">User dan password perangkat tidak disimpan di sini. Simpan di pengelola kata sandi tim.</p>
</x-modal>
@endcan
@endsection
