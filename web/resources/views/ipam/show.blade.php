@extends('layouts.app')
@section('title', 'Subnet ' . $s->cidr_text)
@section('content')
@php($kinds = \App\Services\IpamImport::KINDS)
@php($ST = \App\Http\Controllers\IpamController::STATUS)
<div class="crumbs"><a href="{{ route('ipam.index') }}">IPAM</a> /@foreach($parents as $pa) <a class="mono" href="{{ route('ipam.show', $pa->id) }}">{{ $pa->cidr }}</a> /@endforeach {{ $s->cidr_text }}</div>
<div class="page-head">
    <div><h1 class="mono">{{ $s->cidr_text }}</h1>
        <p><span class="badge plain {{ ['active' => 'ok', 'container' => 'info', 'reserved' => 'warn', 'deprecated' => 'muted'][$s->status] ?? '' }}">{{ $ST[$s->status] ?? $s->status }}</span>
            {{ $s->name ?: 'Tanpa nama' }}{{ $s->role ? ', ' . $s->role : '' }}{{ $s->gateway_text ? ', gateway ' . $s->gateway_text : '' }}{{ $vlan ? ', VLAN ' . $vlan->vid . ' ' . $vlan->name : ($s->vlan ? ', VLAN ' . $s->vlan : '') }}{{ $s->site ? ', ' . $s->site : '' }}{{ $s->note ? ', ' . $s->note : '' }}</p></div>
    <div class="actions"><a class="btn" href="{{ route('ipam.list', ['subnet' => $s->id]) }}"><x-icon name="list"/>Daftar IP subnet ini</a>
        @can('manage-devices')<a class="btn" href="{{ route('ipam.show', ['subnet' => $s->id, 'ubah' => 1]) }}" data-modal-open="subnet-modal"><x-icon name="edit"/>Ubah subnet</a>@endcan</div>
</div>
<div class="grid {{ $big ? '' : 'g-main' }}">
    <div class="stack">
        @if($kids->isNotEmpty() || $s->status === 'container' || $want)
        @php($total = 2 ** (32 - $s->bits))
        <section class="card" id="anak"><div class="hd"><h2>Subnet anak</h2><span class="sub">{{ $kids->count() }} subnet, {{ $total ? round($cover / $total * 100) : 0 }}% terbagi</span></div>
            <div class="bd flush">
            @if($kids->isEmpty())<div class="empty">Belum ada subnet di dalam container ini. Cari blok kosong di bawah, lalu buat subnetnya.</div>@else
            <div class="table-wrap"><table class="t">
                <thead><tr><th>Network</th><th>Status</th><th>VLAN</th><th>Pemakaian</th><th class="num">Terpakai</th></tr></thead>
                <tbody>@foreach($kids as $k)
                    @php($kp = $k->size > 0 ? min(100, $k->used / $k->size * 100) : 0)
                    <tr><td class="name"><a class="mono" href="{{ route('ipam.show', $k->id) }}">{{ $k->cidr }}</a><small>{{ $k->name ?: 'tanpa nama' }}{{ $k->role && strcasecmp($k->role, (string) $k->name) !== 0 ? ', ' . $k->role : '' }}</small></td>
                        <td>{{ $ST[$k->status] ?? $k->status }}</td><td>{{ $k->vlan }}</td>
                        <td style="min-width:100px"><div class="bar {{ $kp >= 90 ? 'crit' : ($kp >= 75 ? 'warn' : '') }}"><span style="width:{{ max(1, $kp) }}%"></span></div></td>
                        <td class="num">{{ $k->used }} / {{ number_format($k->size, 0, ',', '.') }}</td></tr>
                @endforeach</tbody>
            </table></div>@endif
            </div>
            <div class="bd" style="border-top:1px solid var(--color-rule)">
                <form method="get" action="{{ route('ipam.show', $s->id) }}#anak" class="filters" style="padding:0">
                    <label for="ukuran" class="muted">Cari blok kosong berukuran</label>
                    <select class="input" id="ukuran" name="ukuran">@for($b = max($s->bits + 1, 16); $b <= 30; $b++)<option value="{{ $b }}" @selected(($want ?? 24) === $b)>/{{ $b }} ({{ number_format(2 ** (32 - $b) - 2, 0, ',', '.') }} host)</option>@endfor</select>
                    <button class="btn sm">Cari</button>
                </form>
                @if($want)
                    @if(empty($blocks))<p class="txt-warn" style="margin:8px 0 0">Tidak ada blok /{{ $want }} yang kosong di {{ $s->cidr_text }}.</p>@else
                    <div class="blocks" style="margin-top:8px">@foreach($blocks as $b)
                        @can('manage-devices')<a class="btn sm mono" href="{{ route('ipam.index', ['cidr' => $b]) }}" title="Buat subnet {{ $b }}">{{ $b }}</a>@else<span class="badge plain mono">{{ $b }}</span>@endcan
                    @endforeach</div>
                    <p class="muted" style="font-size:12px;margin:6px 0 0">Klik untuk langsung membuat subnet itu. Blok dihitung dari subnet yang tercatat di ANTAREJA.</p>@endif
                @endif
            </div>
        </section>
        @endif
        @if($s->status !== 'container' || $ranges->isNotEmpty())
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
        @endif
        @unless($big)
        <section class="card"><div class="hd"><h2>Peta alamat</h2>
            @php($cnt = collect($grid)->countBy('state'))
            <span class="legend ipleg">
                <span><i class="online"></i>Online {{ $cnt['online'] ?? 0 }}</span>
                <span><i class="nodhcp"></i>Online tanpa lease DHCP {{ $cnt['nodhcp'] ?? 0 }}</span>
                <span><i class="waiting"></i>Waiting {{ $cnt['waiting'] ?? 0 }}</span>
                <span><i class="down"></i>Perangkat down {{ $cnt['down'] ?? 0 }}</span>
                <span><i class="stale"></i>Tidak terhubung {{ ($cnt['stale'] ?? 0) + ($cnt['recorded'] ?? 0) }}</span>
                <span><i class="hollow"></i>Kosong {{ $cnt['free'] ?? 0 }}</span>
            </span></div>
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
                    @php($stText = ['online' => 'online', 'nodhcp' => 'online tanpa lease DHCP', 'waiting' => 'waiting, ada lease tapi tidak terhubung', 'down' => 'perangkat down', 'stale' => 'tidak terhubung sekarang', 'recorded' => 'tercatat, tidak terhubung', 'free' => 'kosong', 'reserved' => 'alamat jaringan atau broadcast', 'conflict' => 'konflik IP', 'gateway' => 'gateway'][$st] ?? '')
                    <span class="ip {{ $st }} {{ ($i['monitored'] ?? false) ? 'mon' : '' }} {{ $g['range']?->tone ? 'in ' . $g['range']->tone : '' }}" title="{{ $g['ip'] }}, {{ $stText }}{{ $label ? ', ' . $label : '' }}{{ ($i['monitored'] ?? false) ? ', dipantau ANTAREJA' : '' }}{{ $g['range'] ? ', ' . $g['range']->purpose : '' }}{{ $i && $i['macs'] ? ', ' . implode(', ', $i['macs']) : '' }}{{ $g['gw'] && $st !== 'gateway' ? ', gateway' : '' }}">{{ last(explode('.', $g['ip'])) }}</span>
                @endforeach
                </div>
                @endforeach
            <p class="muted" style="font-size:12px;margin:10px 0 0">Warna mengikuti pembacaan router terakhir (lease DHCP dan ARP). Angka tebal bergaris biru: dipantau ANTAREJA. Arahkan kursor ke angka untuk nama dan MAC.</p>
            @if($ranges->isNotEmpty())<p class="muted" style="font-size:12px;margin:10px 0 0">Garis warna di bawah angka menandai range peruntukan, sama dengan titik warna di tabel Peruntukan.</p>@endif
            </div></section>
        @endunless
        <section class="card"><div class="hd"><h2>Alamat terpakai dan tercatat</h2><span class="sub">{{ $ips->count() }}</span></div><div class="bd flush">
            @if($ips->isEmpty())<div class="empty">Belum ada alamat terlihat atau tercatat di subnet ini.</div>@else
            <div class="table-wrap"><table class="t">
                <thead><tr><th>IP</th><th>Nama</th><th>MAC</th><th>Di router</th><th>Terakhir aktif</th><th>Router</th></tr></thead>
                <tbody>
                @foreach($ips as $e)
                    @php($rec = $e['record'])
                    <tr class="{{ isset($conflictIps[$e['ip']]) ? 'is-down' : (in_array($e['state'], ['stale', 'recorded'], true) ? 'is-off' : '') }}">
                        <td class="mono"><a href="{{ route('ipam.search', ['q' => $e['ip']]) }}">{{ $e['ip'] }}</a></td>
                        <td>@if($rec){{ $rec->name ?? 'tanpa nama' }}@if($rec->status !== 'active') <span class="badge plain {{ $rec->status === 'deprecated' ? 'warn' : 'info' }}">{{ \App\Http\Controllers\IpamController::IP_STATUS[$rec->status] ?? $rec->status }}</span>@endif<small class="muted"> {{ $kinds[$rec->kind] ?? $rec->kind }}{{ $rec->location ? ', ' . $rec->location : '' }}</small>@endif
                            @if($e['device_id'])<div><a href="{{ route('devices.show', $e['device_id']) }}">{{ $e['device'] }}</a>{{ $e['iface'] ? ' (interface)' : '' }}</div>@elseif(! $rec)<span class="muted">belum tercatat</span>@endif</td>
                        <td class="mono" style="font-size:12.5px">{{ implode(', ', $e['macs']) ?: ($rec->mac ?? 'tidak ada') }}@if(count($e['macs']) > 1) <span class="badge plain warn">{{ count($e['macs']) }} MAC</span>@endif
                            @if($rec && $rec->mac && $e['macs'] && ! in_array(strtolower($rec->mac), $e['macs'], true))<div class="txt-warn" style="font-size:12px">tercatat {{ $rec->mac }}</div>@endif</td>
                        <td class="nowrap">@include('ipam._presence', ['p' => $e['presence']])</td>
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
        @can('manage-devices')
        <section class="card"><div class="hd"><h2>Ambil IP berikutnya</h2></div><div class="bd">
            <form method="post" action="{{ route('ipam.next', $s->id) }}" class="form">@csrf
                <div class="field"><label for="tn_name">Untuk</label><input class="input @error('name') is-err @enderror" id="tn_name" name="name" value="{{ old('name') }}" maxlength="128" placeholder="mis. CCTV GERBANG 2" required><x-field-error name="name"/></div>
                <div class="row">
                    <div class="field"><label for="tn_kind">Jenis</label><select class="input" id="tn_kind" name="kind">@foreach($kinds as $k => $v)<option value="{{ $k }}" @selected(old('kind', 'lain') === $k)>{{ $v }}</option>@endforeach</select></div>
                    @if($ranges->isNotEmpty())<div class="field"><label for="tn_range">Dari range</label><select class="input" id="tn_range" name="range_id"><option value="">seluruh subnet</option>@foreach($ranges as $r)<option value="{{ $r->id }}">{{ $r->purpose }}</option>@endforeach</select></div>@endif
                </div>
                <button class="btn primary sm">Ambil dan cadangkan</button>
            </form>
            <p class="muted" style="font-size:12px;margin:8px 0 0">IP kosong pertama langsung dicatat dengan status Dicadangkan, jadi tidak diambil orang lain.</p>
        </div></section>
        @endcan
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
                    <div class="field"><label for="status">Status</label><select class="input" id="status" name="status">@foreach($ST as $k => $v)<option value="{{ $k }}" @selected($s->status === $k)>{{ $v }}</option>@endforeach</select></div>
                    <div class="field"><label for="role">Peran</label><input class="input" id="role" name="role" list="roles" value="{{ $s->role }}" maxlength="32"></div>
                </div>
                <datalist id="roles">@foreach($roles as $r)<option value="{{ $r }}">@endforeach</datalist>
                @if($vlans->isNotEmpty())<div class="field"><label for="vlan_id">VLAN terdaftar</label><select class="input" id="vlan_id" name="vlan_id"><option value="">tidak ada</option>@foreach($vlans as $v)<option value="{{ $v->id }}" @selected((int) $s->vlan_id === $v->id)>{{ $v->vid }} {{ $v->name }}{{ $v->grp ? ', ' . $v->grp : '' }}</option>@endforeach</select></div>@endif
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
