@extends('layouts.app')
@section('title', 'VLAN & STP')
@php
    $ago = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->diffForHumans() : '';
    $showMacs = $vlans->sum('macs') > 0;
    $portLink = fn ($devId, $ifIndex, $label) => '<a href="'.e(route('ports.show', [$devId, $ifIndex])).'">'.e($label ?: 'port '.$ifIndex).'</a>';
@endphp
@section('content')
<div class="page-head"><div><h1>VLAN &amp; STP</h1>
    <p>Semua VLAN yang terbaca dari switch dan router, dan kondisi spanning tree (STP), pengaman yang mencegah jaringan macet kalau ada kabel yang membentuk lingkaran. Diperbarui otomatis tiap putaran SNMP.</p></div></div>

<div class="kpis">
    <a class="kpi" href="#vlan"><div class="lbl">VLAN</div><div class="val">{{ $stats['vlans'] }}</div><div class="note">dari switch dan router</div></a>
    <a class="kpi" href="#stp"><div class="lbl">Switch dengan STP</div><div class="val">{{ $stats['switches'] }}</div><div class="note">{{ $stats['roots'] }} root bridge</div></a>
    <a class="kpi" href="#stp"><div class="lbl">Port cadangan</div><div class="val">{{ $stats['blocked'] }}</div><div class="note">diblokir STP, normal</div></a>
    <a class="kpi {{ $stats['unstable'] ? 'crit' : ($stats['changed'] ? 'warn' : '') }}" href="#stp"><div class="lbl">STP tidak stabil</div><div class="val">{{ $stats['unstable'] }}</div>
        <div class="note">{{ $stats['changed'] ? $stats['changed'].' switch berubah dalam 24 jam' : 'tidak ada perubahan 24 jam' }}</div></a>
</div>

<section class="card vl-checks">
    <div class="hd"><h2>Perlu dicek</h2>@if($checks)<span class="sub">{{ count($checks) }}</span>@endif</div>
    <div class="bd">
        @if(! $checks)
            <p class="vl-ok"><x-icon name="check"/>Tidak ada yang perlu dicek. VLAN konsisten dan STP stabil.</p>
        @else
            <ul class="vl-list">
            @foreach($checks as $c)
                <li class="{{ $c['tone'] }}"><span class="badge {{ $c['tone'] }} plain">{{ ['crit' => 'Penting', 'warn' => 'Rapikan', 'info' => 'Info'][$c['tone']] }}</span>
                    <div><b>@if(! empty($c['url']))<a href="{{ $c['url'] }}">{{ $c['title'] }}</a>@else{{ $c['title'] }}@endif</b><p>{{ $c['body'] }}</p></div></li>
            @endforeach
            </ul>
        @endif
        <details class="tpl vl-help"><summary>Cara membaca halaman ini</summary>
            <dl>
                <dt>VLAN</dt><dd>Jaringan terpisah di dalam switch yang sama, misalnya VLAN 20 untuk CCTV dan VLAN 30 untuk FMS. Perangkat beda VLAN tidak saling lihat kecuali lewat router (gateway).</dd>
                <dt>Port akses</dt><dd>Port switch yang VLAN bawaannya (untagged) VLAN tersebut. Biasanya port ke kamera, PC, atau AP. Port trunk antar switch juga punya VLAN bawaan, umumnya VLAN 1.</dd>
                <dt>Gateway</dt><dd>Interface VLAN di router atau switch layer 3 (misalnya vlan20 atau ether2.20). Kalau down, perangkat di VLAN itu tidak bisa keluar ke jaringan lain.</dd>
                <dt>Perangkat terlihat</dt><dd>Jumlah alamat MAC yang terlihat di VLAN itu dalam 24 jam terakhir, dari tabel MAC switch.</dd>
                <dt>Root bridge</dt><dd>Switch pusat yang dipilih STP. Semua switch lain menghitung jalur terpendek ke switch ini. Sebaiknya core switch, diatur lewat prioritas bridge (angka lebih kecil menang).</dd>
                <dt>Port cadangan</dt><dd>Port yang sengaja diblokir STP karena ada jalur lain ke root. Ini normal dan justru yang mencegah loop. Port ini otomatis aktif kalau jalur utama putus.</dd>
                <dt>Stabil atau tidak</dt><dd>STP yang sehat jarang berubah. Kalau berubah {{ \App\Http\Controllers\VlanController::FLAP_LIMIT }} kali atau lebih dalam 1 jam, ANTAREJA membuat problem karena biasanya ada port yang naik turun atau loop kabel.</dd>
            </dl>
        </details>
    </div>
</section>

<section class="card" id="vlan" data-row-filter-card>
    <div class="hd"><h2>VLAN</h2><span class="sub" data-row-count>{{ $vlans->count() }}</span>
        @if($vlans->count() > 5)<input class="input sm vl-filter" type="search" data-row-filter value="{{ $q }}" placeholder="Cari nomor, nama, atau switch" aria-label="Cari VLAN">@endif</div>
    <div class="bd flush">
    @if($vlans->isEmpty())<div class="empty">Belum ada VLAN terbaca.</div>@else
    <div class="table-wrap"><table class="t vl-table"><thead><tr><th class="num">VLAN</th><th>Nama</th><th>Ada di switch</th><th>Port akses</th><th>Gateway</th>@if($showMacs)<th class="num">Perangkat terlihat</th>@endif</tr></thead><tbody>
    @foreach($vlans as $v)
        <tr data-row data-text="{{ $v['text'] }}">
            <td class="num"><span class="vl-id">{{ $v['id'] }}</span></td>
            <td>@if($v['name'])<b>{{ $v['name'] }}</b>@else<span class="muted">tanpa nama</span>@endif
                @foreach($v['issues'] as $is)<div><span class="badge {{ $is === 'Gateway down' ? 'crit' : 'warn' }} plain">{{ $is }}</span></div>@endforeach</td>
            <td>@if($v['devices']->isEmpty())<span class="muted">hanya di router</span>@else
                @foreach($v['devices'] as $d)<a href="{{ route('devices.show', $d->device_id) }}">{{ $d->device }}</a>@if($v['mismatch'] && $d->name !== $v['name']) <span class="txt-warn">(namanya {{ $d->name ?: 'kosong' }})</span>@endif{{ $loop->last ? '' : ', ' }}@endforeach @endif</td>
            <td>@if(! $v['portCount'])<span class="muted">tidak ada</span>@else
                <details class="vl-ports"><summary>{{ $v['portCount'] }} port</summary>
                    @foreach($v['ports'] as $dev => $list)<div><span class="muted">{{ $dev }}:</span> @foreach($list as $p){!! $portLink($p->device_id, $p->if_index, $p->name) !!}@if(! $p->oper_up)<span class="muted"> (down)</span>@endif{{ $loop->last ? '' : ', ' }}@endforeach</div>@endforeach
                </details>@endif</td>
            <td>@forelse($v['gateways'] as $i){!! $portLink($i->device_id, $i->if_index, $i->device.' '.$i->name) !!} <span class="badge {{ $i->oper_up ? 'ok' : 'crit' }} plain">{{ $i->oper_up ? 'up' : 'down' }}</span>@if(! $loop->last)<br>@endif @empty<span class="muted">tidak terbaca</span>@endforelse</td>
            @if($showMacs)<td class="num">{{ $v['macs'] ?: '' }}</td>@endif
        </tr>
    @endforeach
    </tbody></table></div>
    <div class="empty" data-row-none hidden>Tidak ada VLAN yang cocok.</div>
    @endif
    </div>
</section>

<section class="card" id="stp"><div class="hd"><h2>Spanning tree</h2><span class="sub">{{ $stats['switches'] }} switch</span></div><div class="bd flush">
    @if($domains->isEmpty())<div class="empty">Belum ada switch yang melaporkan STP.</div>@else
    @foreach($domains as $dm)
        <div class="vl-domain">
            <h3>@if($dm['root'] === '')Tanpa root bridge terbaca
                @else Root bridge:
                    @if($dm['rootDev'])<a href="{{ route('devices.show', $dm['rootDev']['id']) }}">{{ $dm['rootDev']['name'] }}</a>
                    @else<span>switch di luar pantauan</span>@endif
                    <small class="muted">prioritas {{ $dm['prio'] }}, MAC <span class="mono">{{ $dm['mac'] }}</span></small>
                @endif</h3>
            <div class="table-wrap"><table class="t"><thead><tr><th>Switch</th><th>Peran</th><th>Port cadangan</th><th>Kondisi</th><th>Terakhir berubah</th></tr></thead><tbody>
            @foreach($dm['switches'] as $s)
                <tr><td class="name"><a href="{{ route('devices.show', $s->id) }}">{{ $s->name }}</a></td>
                    <td>@if($s->is_root)<span class="badge info plain">Root bridge</span>
                        @else ke root lewat {!! $portLink($s->id, $s->stp_root_port, $s->root_if) !!}@endif</td>
                    <td>@forelse($s->blocked as $b){!! $portLink($s->id, $b->if_index, $b->name) !!}{{ $loop->last ? '' : ', ' }}@empty<span class="muted">tidak ada</span>@endforelse</td>
                    <td>@if($s->state === 'unstable')<span class="badge crit">Tidak stabil, {{ $s->h }} kali dalam 1 jam</span>
                        @elseif($s->state === 'changed')<span class="badge warn plain">Berubah {{ $s->d }} kali dalam 24 jam</span>
                        @else<span class="badge ok plain">Stabil</span>@endif
                        <div class="muted vl-total">{{ number_format($s->stp_top_changes, 0, ',', '.') }} perubahan sejak switch menyala</div></td>
                    <td class="muted">{{ $ago($s->stp_last_change_at) }}</td></tr>
            @endforeach
            </tbody></table></div>
        </div>
    @endforeach
    @endif
</div></section>

@if($unnumbered->isNotEmpty())
<section class="card"><div class="hd"><h2>Interface VLAN tanpa nomor di nama</h2><span class="sub">{{ $unnumbered->count() }}</span></div><div class="bd flush">
    <table class="t"><tbody>
    @foreach($unnumbered as $i)
        <tr><td class="name"><a href="{{ route('ports.show', [$i->device_id, $i->if_index]) }}">{{ $i->name }}</a>@if($i->alias)<small>{{ $i->alias }}</small>@endif</td><td>{{ $i->device }}</td>
            <td><span class="badge {{ $i->oper_up ? 'ok' : 'crit' }} plain">{{ $i->oper_up ? 'up' : 'down' }}</span></td></tr>
    @endforeach
    </tbody></table>
    <p class="hint muted" style="margin:0;padding:var(--space-sm) var(--space-md)">Perangkat melaporkan interface ini sebagai VLAN, tetapi nomornya tidak tersedia lewat SNMP. Beri nama yang memuat nomor (misalnya vlan20-cctv) supaya masuk ke tabel VLAN di atas.</p>
</div></section>
@endif
@if($noVlan->isNotEmpty())
<section class="card"><div class="hd"><h2>Switch tanpa VLAN terbaca</h2><span class="sub">{{ $noVlan->count() }}</span></div><div class="bd">
    <p style="margin-top:0">@foreach($noVlan as $d)<a href="{{ route('devices.show', $d->id) }}">{{ $d->name }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</p>
    <p class="muted" style="margin-bottom:0">Switch ini terbaca lewat SNMP tetapi tidak melaporkan VLAN. Periksa: view SNMP di perangkat mencakup Q-BRIDGE-MIB (.1.3.6.1.2.1.17.7) dan IF-MIB; di MikroTik, VLAN dibuat sebagai interface (/interface vlan) atau lewat bridge VLAN filtering. Data muncul setelah putaran SNMP berikutnya, paling lama 2 menit.</p>
</div></section>
@endif
@endsection
