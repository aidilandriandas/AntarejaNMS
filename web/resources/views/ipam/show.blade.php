@extends('layouts.app')
@section('title', 'Subnet ' . $s->cidr_text)
@section('content')
@php($kinds = \App\Services\IpamImport::KINDS)
<div class="crumbs"><a href="{{ route('ipam.index') }}">IPAM</a> / {{ $s->cidr_text }}</div>
<div class="page-head">
    <div><h1 class="mono">{{ $s->cidr_text }}</h1>
        <p>{{ $s->name ?: 'Tanpa nama' }}{{ $s->gateway_text ? ', gateway ' . $s->gateway_text : '' }}{{ $s->site ? ', ' . $s->site : '' }}{{ $s->note ? ', ' . $s->note : '' }}</p></div>
    <div class="actions"><a class="btn" href="{{ route('ipam.list', ['subnet' => $s->id]) }}"><x-icon name="list"/>Daftar IP subnet ini</a>
        @can('manage-devices')<a class="btn" href="{{ route('ipam.show', ['subnet' => $s->id, 'ubah' => 1]) }}" data-modal-open="subnet-modal"><x-icon name="edit"/>Ubah subnet</a>@endcan</div>
</div>
<div class="grid {{ $big ? '' : 'g-main' }}">
    <div class="stack">
        <section class="card" id="peruntukan"><div class="hd"><h2>Peruntukan</h2><span class="sub">{{ $ranges->count() }} range</span>
            @can('manage-devices')<span class="hd-actions"><a class="btn sm primary" href="{{ route('ipam.show', ['subnet' => $s->id, 'range_baru' => 1]) }}" data-modal-open="range-modal"><x-icon name="plus"/>Tambah range</a></span>@endcan</div><div class="bd flush">
            @if($ranges->isEmpty())<div class="empty">Belum ada range peruntukan. Klik <b>Tambah range</b>, mis. 10.24.5.2 sampai 10.24.5.254 untuk PC SH, atau impor dari Excel.</div>@else
            <div class="table-wrap"><table class="t">
                <thead><tr><th>Peruntukan</th><th>Range</th><th>Pemakaian</th><th class="num">Terpakai</th><th>IP kosong berikutnya</th>@can('manage-devices')<th></th>@endcan</tr></thead>
                <tbody>
                @foreach($ranges as $r)
                    @php($pct = $r->size ? min(100, $r->used / $r->size * 100) : 0)
                    <tr>
                        <td class="name nowrap"><span class="rg-dot {{ $r->tone }}" aria-hidden="true"></span>{{ $r->purpose }}@if($r->note)<small>{{ $r->note }}</small>@endif</td>
                        <td class="mono nowrap">{{ $r->start_ip }} sampai {{ $r->end_ip }}</td>
                        <td style="min-width:80px"><div class="bar {{ $pct >= 90 ? 'crit' : ($pct >= 75 ? 'warn' : '') }}"><span style="width:{{ max(1, $pct) }}%"></span></div></td>
                        <td class="num">{{ $r->used }} / {{ number_format($r->size, 0, ',', '.') }}</td>
                        <td class="mono">@if($r->next)<a href="{{ route('ipam.list', ['ip' => $r->next]) }}#catat" title="Catat IP ini">{{ $r->next }}</a>@else<span class="txt-warn">penuh</span>@endif</td>
                        @can('manage-devices')<td class="right nowrap"><a class="btn sm" href="{{ route('ipam.show', ['subnet' => $s->id, 'range' => $r->id]) }}" aria-label="Ubah range {{ $r->purpose }}" title="Ubah"><x-icon name="edit"/></a>
                            <form method="post" action="{{ route('ipam.ranges.destroy', $r->id) }}" data-confirm="Hapus range {{ $r->purpose }}?" style="display:inline">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus range {{ $r->purpose }}"><x-icon name="trash"/></button></form></td>@endcan
                    </tr>
                @endforeach
                </tbody>
            </table></div>@endif
        </div></section>
        @unless($big)
        <section class="card"><div class="hd"><h2>Peta alamat</h2>
            <span class="legend"><i style="background:var(--info)"></i>Dipantau ANTAREJA <i style="background:var(--ok)"></i>Terlihat 7 hari <i class="rec"></i>Tercatat, tidak terlihat <i style="background:var(--warn)"></i>Lama <i style="background:var(--crit)"></i>Konflik <i class="hollow"></i>Kosong</span></div>
            <div class="bd">
                @foreach(array_chunk($grid, 256) as $block)
                @if(count($grid) > 256)
                    @php($blkRanges = collect($block)->pluck('range')->filter()->unique('id')->pluck('purpose')->implode(', '))
                    <div class="ipblock-hd"><span class="mono">{{ $block[0]['ip'] }}/24</span>@if($blkRanges)<span class="muted">{{ $blkRanges }}</span>@endif</div>
                @endif
                <div class="ipgrid {{ count($grid) > 256 ? 'dense' : '' }}">
                @foreach($block as $g)
                    @php($st = isset($conflictIps[$g['ip']]) ? 'conflict' : $g['state'])
                    @php($i = $g['info'])
                    @php($label = $i['record']->name ?? $i['device'] ?? null)
                    <span class="ip {{ $st }} {{ $g['range']?->tone ? 'in ' . $g['range']->tone : '' }}" title="{{ $g['ip'] }}{{ $label ? ', ' . $label : '' }}{{ $g['range'] ? ', ' . $g['range']->purpose : '' }}{{ $i && $i['macs'] ? ', ' . implode(', ', $i['macs']) : '' }}{{ $g['gw'] ? ', gateway' : '' }}{{ $st === 'free' ? ', kosong' : '' }}{{ $st === 'recorded' ? ', tercatat tapi tidak terlihat 7 hari' : '' }}{{ $st === 'reserved' ? ', alamat jaringan/broadcast' : '' }}">{{ last(explode('.', $g['ip'])) }}</span>
                @endforeach
                </div>
                @endforeach
            @if($ranges->isNotEmpty())<p class="muted" style="font-size:12px;margin:10px 0 0">Garis warna di bawah angka menandai range peruntukan, sama dengan titik warna di tabel Peruntukan.</p>@endif
            </div></section>
        @endunless
        <section class="card"><div class="hd"><h2>Alamat terpakai dan tercatat</h2><span class="sub">{{ $ips->count() }}</span></div><div class="bd flush">
            @if($ips->isEmpty())<div class="empty">Belum ada alamat terlihat atau tercatat di subnet ini.</div>@else
            <div class="table-wrap"><table class="t">
                <thead><tr><th>IP</th><th>Nama</th><th>MAC</th><th>Terakhir terlihat</th><th>Router</th></tr></thead>
                <tbody>
                @foreach($ips as $e)
                    @php($rec = $e['record'])
                    <tr class="{{ isset($conflictIps[$e['ip']]) ? 'is-down' : (in_array($e['state'], ['stale', 'recorded'], true) ? 'is-off' : '') }}">
                        <td class="mono"><a href="{{ route('ipam.search', ['q' => $e['ip']]) }}">{{ $e['ip'] }}</a></td>
                        <td>@if($rec){{ $rec->name ?? 'tanpa nama' }}<small class="muted"> {{ $kinds[$rec->kind] ?? $rec->kind }}{{ $rec->location ? ', ' . $rec->location : '' }}</small>@endif
                            @if($e['device_id'])<div><a href="{{ route('devices.show', $e['device_id']) }}">{{ $e['device'] }}</a>{{ $e['iface'] ? ' (interface)' : '' }}</div>@elseif(! $rec)<span class="muted">belum tercatat</span>@endif</td>
                        <td class="mono" style="font-size:12.5px">{{ implode(', ', $e['macs']) ?: ($rec->mac ?? 'tidak ada') }}@if(count($e['macs']) > 1) <span class="badge plain warn">{{ count($e['macs']) }} MAC</span>@endif
                            @if($rec && $rec->mac && $e['macs'] && ! in_array($rec->mac, $e['macs'], true))<div class="txt-warn" style="font-size:12px">tercatat {{ $rec->mac }}</div>@endif</td>
                        <td class="nowrap">{{ $e['last_seen'] ? \Illuminate\Support\Carbon::parse($e['last_seen'])->diffForHumans() : 'tidak terlihat' }}</td>
                        <td>{{ $e['reporter'] ?? 'tidak ada' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>@endif
        </div></section>
    </div>
    @unless($big)
    <div class="stack">
        <section class="card"><div class="hd"><h2>IP kosong</h2></div><div class="bd">
            @if(empty($free))<p class="muted" style="margin:0">Tidak ada IP kosong.</p>@else
            <div class="mono" style="font-size:13px;line-height:1.9">{{ implode(', ', $free) }}</div>
            <p class="muted" style="font-size:12px;margin:8px 0 0">Kosong = tidak tercatat, bukan perangkat terdaftar, dan tidak terlihat di ARP. Tetap cek ulang (ping) sebelum dipakai: perangkat yang mati lama tidak tampil di ARP.</p>@endif
        </div></section>
    </div>
    @endunless
</div>
@can('manage-devices')
@php($rangeErr = $errors->hasAny(['start_ip', 'end_ip', 'purpose']))
<x-modal id="range-modal" :title="$edit ? 'Ubah range ' . $edit->purpose : 'Tambah range peruntukan'" :open="(bool) ($edit || $rangeErr || request('range_baru'))" :close="route('ipam.show', $s->id)">
    <form method="post" action="{{ $edit ? route('ipam.ranges.update', $edit->id) : route('ipam.ranges.store', $s->id) }}" class="form">
                @csrf @if($edit) @method('PUT') @endif
                <div class="row">
                    <div class="field"><label for="start_ip">IP awal</label><input class="input mono @error('start_ip') is-err @enderror" id="start_ip" name="start_ip" value="{{ old('start_ip', $edit?->start_ip) }}" placeholder="{{ long2ip(ip2long($s->net) + 2) }}" required><x-field-error name="start_ip"/></div>
                    <div class="field"><label for="end_ip">IP akhir</label><input class="input mono @error('end_ip') is-err @enderror" id="end_ip" name="end_ip" value="{{ old('end_ip', $edit?->end_ip) }}" required><x-field-error name="end_ip"/></div>
                </div>
                <div class="field"><label for="purpose">Peruntukan</label><input class="input @error('purpose') is-err @enderror" id="purpose" name="purpose" value="{{ old('purpose', $edit?->purpose) }}" placeholder="PC SH, CCTV, Printer" required><x-field-error name="purpose"/></div>
                <div class="field"><label for="rnote">Catatan</label><input class="input" id="rnote" name="note" value="{{ old('note', $edit?->note) }}"></div>
                <div class="form-foot"><a class="btn" href="{{ route('ipam.show', $s->id) }}" data-modal-cancel>Batal</a>@if($edit)<button class="btn primary">Simpan range</button>@else<button class="btn primary"><x-icon name="plus"/>Tambah range</button>@endif</div>
            </form>
</x-modal>
<x-modal id="subnet-modal" title="Ubah subnet {{ $s->cidr_text }}" :open="(bool) (request('ubah') || $errors->has('gateway'))" :close="route('ipam.show', $s->id)">
    <form method="post" action="{{ route('ipam.update', $s->id) }}" class="form">
                @csrf @method('PUT')
                <div class="field"><label for="name">Nama</label><input class="input" id="name" name="name" value="{{ $s->name }}"></div>
                <div class="row">
                    <div class="field"><label for="gateway">Gateway</label><input class="input mono @error('gateway') is-err @enderror" id="gateway" name="gateway" value="{{ old('gateway', $s->gateway_text) }}"><x-field-error name="gateway"/></div>
                    <div class="field"><label for="site_id">Site</label><select class="input" id="site_id" name="site_id"><option value="">tidak ada</option>@foreach($sites as $st)<option value="{{ $st->id }}" @selected($s->site_id == $st->id)>{{ $st->code }}</option>@endforeach</select></div>
                </div>
                <div class="field"><label for="note">Catatan</label><textarea class="input" id="note" name="note" rows="2">{{ $s->note }}</textarea></div>
                <div class="form-foot"><a class="btn" href="{{ route('ipam.show', $s->id) }}" data-modal-cancel>Batal</a><button class="btn primary">Simpan</button></div>
            </form>
            <form method="post" action="{{ route('ipam.destroy', $s->id) }}" data-confirm="Hapus subnet {{ $s->cidr_text }} beserta range peruntukannya?" style="margin-top:12px">@csrf @method('DELETE')<button class="btn danger sm"><x-icon name="trash"/>Hapus subnet</button></form>
</x-modal>
@endcan
@endsection
