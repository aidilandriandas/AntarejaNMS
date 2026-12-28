@extends('layouts.app')
@section('title', 'Bandwidth')
@section('content')
@php($B = \App\Services\Bandwidth::class)
@php($can = auth()->user()->can('manage-devices'))
<div class="page-head" data-autoreload="300">
    <div><h1>Bandwidth</h1><p>Siapa yang memakai bandwidth, batas yang sudah ada di router, dan saran supaya WiFi tidak boros dan jaringan tidak lemot. Skrip queue dibuat di sini untuk disalin sendiri ke router, tidak dikirim otomatis.</p></div>
</div>

@if($isps)
<div class="kpis">
    @foreach(array_slice($isps, 0, 4) as $i)
        @php($pct = $i['mbps'] && $i['peak'] !== null ? round($i['peak'] / ($i['mbps'] * 1e6) * 100) : null)
        <div class="kpi {{ $pct !== null ? ($pct >= 90 ? 'crit' : ($pct >= 75 ? 'warn' : 'ok')) : '' }}"><div class="lbl">{{ $i['name'] }}</div>
            <div class="val">{{ $pct !== null ? $pct . '%' : ($i['now'] !== null ? $B::mbps($i['now']) : 'tidak ada data') }}</div>
            <div class="note">@if($pct !== null)puncak 24 jam {{ $B::mbps($i['peak']) }} dari {{ $B::mbps($i['mbps'] * 1e6) }}@elseif(! $i['mbps'])kapasitas belum diisi @else port belum dipilih @endif</div></div>
    @endforeach
</div>
@endif

<section class="card"><div class="hd"><h2>Saran</h2><span class="sub">{{ count($advice) }}</span></div><div class="bd flush">
    @if(empty($advice))<div class="empty">Tidak ada saran. Batas yang ada sudah menutup WiFi dan pemakai besar.</div>@else
    <ul class="advice">
    @foreach($advice as [$tone, $title, $body, $act])
        <li class="{{ $tone }}"><x-icon :name="$tone === 'info' ? 'info' : 'alert'"/><div><b>{{ $title }}</b><p>{{ $body }}</p></div>
            @if($act)<a class="btn sm" href="{{ $act[1] }}">{{ $act[0] }}</a>@endif</li>
    @endforeach
    </ul>@endif
</div></section>

<details class="card help-details" style="margin-top:var(--space-md)"><summary>Cara membatasi yang bagus</summary><div>
    <p style="margin-top:0"><b>1. Batasi total sedikit di bawah kapasitas ISP.</b> Sekitar 90% dari bandwidth langganan. Antrean jadi terjadi di router yang bisa mengatur, bukan di modem ISP. Hasilnya latensi tetap rendah walau link sibuk.</p>
    <p><b>2. WiFi pakai PCQ.</b> Bandwidth dibagi rata ke semua pengguna yang aktif. Tambahkan batas per pengguna: tamu sekitar 2 Mbps turun dan 1 Mbps naik, karyawan sekitar 5 Mbps dan 2 Mbps. Angka per pengguna 0 artinya hanya dibagi rata tanpa batas.</p>
    <p><b>3. Queue khusus di atas queue umum.</b> Simple queue dibaca dari atas. Batas untuk satu IP harus diletakkan di atas batas untuk satu subnet.</p>
    <p><b>4. CCTV jangan dipotong.</b> Atur bitrate di kamera atau NVR dan jangan lewatkan trafik CCTV ke ISP. Queue kecil membuat gambar patah.</p>
    <p><b>5. Update besar lewat jalur lokal.</b> Update Windows dan antivirus lebih hemat lewat server update lokal, atau dijadwalkan di luar jam kerja.</p>
    <p style="margin-bottom:0"><b>FortiGate.</b> Pakai Traffic Shaping per IP di Policy &amp; Objects dengan angka yang sama, lalu pasang di kebijakan firewall untuk subnet WiFi.</p>
</div></details>

<div class="grid g-2" style="margin-top:var(--space-lg)">
<section class="card"><div class="hd"><h2>Pemakai terbesar</h2><span class="sub">24 jam, {{ $B::bytes($total) }}, per 5 menit</span></div><div class="bd flush">
    @if($usage->isEmpty())<div class="empty">Belum ada data flow. Lihat saran di atas untuk menyalakan Traffic Flow di MikroTik.</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>IP</th><th class="num">Turun</th><th class="num">Naik</th><th>Porsi</th><th>Dibatasi</th></tr></thead>
        <tbody>@foreach($usage as $u)
            @php($pct = $total ? $u->total / $total * 100 : 0)
            <tr><td class="name"><a class="mono" href="{{ route('ipam.search', ['q' => $u->ip]) }}">{{ $u->ip }}</a><small>{{ $u->name ?? 'tanpa nama' }}{{ $u->subnet ? ', ' . ($u->subnet->name ?: $u->subnet->cidr) : '' }}</small></td>
                <td class="num nowrap">{{ $B::bytes($u->down) }}</td><td class="num nowrap">{{ $B::bytes($u->up) }}</td>
                <td style="min-width:90px"><div class="bar {{ $pct >= 25 ? 'warn' : '' }}"><span style="width:{{ max(1, $pct) }}%"></span></div><small class="muted">{{ round($pct) }}%</small></td>
                <td>@if($u->limit)<span class="txt-ok">{{ $u->limit }}</span>@else<span class="muted">tidak</span>@if($can) <a href="{{ route('bandwidth.index', ['target' => $u->ip]) }}#paket">batasi</a>@endif
                    @if($u->via)<small class="muted" style="display:block">kena {{ $u->via }}{{ str_starts_with($u->via, 'paket') ? '' : ', tanpa batas' }}</small>@endif @endif</td></tr>
        @endforeach</tbody>
    </table></div>@endif
</div></section>

<section class="card"><div class="hd"><h2>Queue di router</h2><span class="sub">{{ $queues->count() }}</span></div><div class="bd flush">
    @if($queues->isEmpty())<div class="empty">@if($routers->isEmpty())Belum ada router MikroTik yang dibaca. Isi User dan Password SSH router, lalu pilih <b>MikroTik (lewat SSH)</b> di bagian Mapping IP otomatis.
        @if($can && $allRouters->isNotEmpty())<div class="filters" style="justify-content:center;margin-top:10px">@foreach($allRouters->take(8) as $r)<a class="btn sm" href="{{ route('devices.edit', ['device' => $r->id, 'buka' => 'ipmap']) }}#ssh"><x-icon name="edit"/>Isi login {{ $r->name }}</a>@endforeach</div>@endif
        @else Router sudah dibaca, tapi belum ada simple queue.@endif</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Queue</th><th>Target</th><th class="num">Maks turun</th><th class="num">Maks naik</th></tr></thead>
        <tbody>@foreach($queues as $q)
            <tr class="{{ $q->disabled ? 'is-off' : '' }}"><td class="name">{{ $q->name }}<small>{{ $q->router }}{{ $q->disabled ? ', nonaktif' : '' }}{{ $q->dynamic ? ', dinamis' : '' }}{{ str_contains((string) $q->queue_kind, 'pcq') ? ', PCQ' : '' }}{{ $q->comment ? ', ' . $q->comment : '' }}</small></td>
                <td class="mono" style="font-size:12.5px;word-break:break-all">{{ \Illuminate\Support\Str::limit($q->target, 80) }}</td>
                <td class="num nowrap">{{ $B::mbps($q->max_down) }}</td><td class="num nowrap">{{ $B::mbps($q->max_up) }}</td></tr>
        @endforeach</tbody>
    </table></div>@endif
</div></section>
</div>

<section class="card" id="skrip" style="margin-top:var(--space-lg)"><div class="hd"><h2>Paket batas</h2><span class="sub">{{ $policies->count() }}</span></div><div class="bd flush">
    @if($policies->isEmpty())<div class="empty">Belum ada paket. Buat dari saran di atas, atau isi form di bawah.</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Paket</th><th>Target</th><th>Cara</th><th class="num">Total turun / naik</th><th class="num">Per pengguna</th>@if($can)<th></th>@endif</tr></thead>
        <tbody>@foreach($policies as $p)
            <tr><td class="name">{{ $p->name }}<small>{{ $p->router ?? 'router belum dipilih' }}{{ $p->note ? ', ' . $p->note : '' }}</small></td>
                <td class="mono">{{ $p->target }}</td><td>{{ $p->mode === 'pcq' ? 'PCQ bagi rata' : 'Batas bersama' }}</td>
                <td class="num nowrap">{{ $B::mbps($p->total_down * 1000) }} / {{ $B::mbps($p->total_up * 1000) }}</td>
                <td class="num nowrap">{{ $p->mode === 'pcq' ? ($p->user_down || $p->user_up ? $B::mbps($p->user_down * 1000) . ' / ' . $B::mbps($p->user_up * 1000) : 'bagi rata') : '' }}</td>
                @if($can)<td class="right nowrap"><a class="btn sm" href="{{ route('bandwidth.index', ['ubah' => $p->id]) }}#paket" aria-label="Ubah paket {{ $p->name }}"><x-icon name="edit"/></a>
                    <form method="post" action="{{ route('bandwidth.destroy', $p->id) }}" class="inline-form" data-confirm="Hapus paket {{ $p->name }}? Queue yang sudah dipasang di router tidak ikut terhapus.">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus paket {{ $p->name }}"><x-icon name="trash"/></button></form></td>@endif</tr>
        @endforeach</tbody>
    </table></div>
    @if($can)
    @foreach($policies->groupBy(fn ($p) => (int) $p->router_id) as $rid => $group)
        @php($script = $B::script($group, $group->first()->router ?? 'router'))
        <div style="border-top:1px solid var(--color-rule);padding:14px 18px">
            <div class="filters" style="padding:0 0 8px"><b>Skrip untuk {{ $group->first()->router ?? 'router belum dipilih' }}</b>
                <button type="button" class="btn sm" data-copy="#skrip-{{ $rid }}">Salin</button>
                <a class="btn sm" href="{{ route('bandwidth.script', $rid) }}"><x-icon name="download"/>Unduh .rsc</a></div>
            <textarea class="input mono script-box" id="skrip-{{ $rid }}" rows="{{ min(24, substr_count($script, "\n") + 2) }}" readonly aria-label="Skrip queue">{{ $script }}</textarea>
            <p class="muted" style="font-size:12px;margin:6px 0 0">Tempel di Terminal Winbox atau SSH router itu. Periksa dulu sebelum dijalankan. Setelah dipasang, queue akan terbaca kembali di tabel Queue di router dalam 15 menit.</p>
        </div>
    @endforeach
    @endif
    @endif
</div></section>

@if($can)
@php($e = $edit ?? $pre)
<section class="card" id="paket" style="margin-top:var(--space-lg)"><div class="hd"><h2>{{ $edit ? 'Ubah paket ' . $edit->name : 'Buat paket batas' }}</h2></div><div class="bd">
    <form method="post" action="{{ $edit ? route('bandwidth.update', $edit->id) : route('bandwidth.store') }}" class="form">@csrf @if($edit) @method('PUT') @endif
        <div class="row r3">
            <div class="field"><label for="b_name">Nama paket</label><input class="input @error('name') is-err @enderror" id="b_name" name="name" maxlength="64" value="{{ old('name', $e?->name) }}" placeholder="mis. WiFi tamu Office" required><x-field-error name="name"/></div>
            <div class="field"><label for="b_router">Router</label><select class="input" id="b_router" name="router_id"><option value="">pilih nanti</option>@foreach($allRouters as $r)<option value="{{ $r->id }}" @selected((int) old('router_id', $e?->router_id) === $r->id)>{{ $r->name }}</option>@endforeach</select></div>
            <div class="field"><label for="b_mode">Cara</label><select class="input" id="b_mode" name="mode">@foreach($B::MODES as $k => $v)<option value="{{ $k }}" @selected(old('mode', $e?->mode ?? 'pcq') === $k)>{{ $v }}</option>@endforeach</select></div>
        </div>
        <div class="row">
            <div class="field"><label for="b_subnet">Subnet</label><select class="input" id="b_subnet" name="subnet_id"><option value="">tidak dari subnet</option>@foreach($subnets as $s)<option value="{{ $s->id }}" @selected((int) old('subnet_id', $e?->subnet_id) === $s->id)>{{ $s->cidr }}{{ $s->name ? ' ' . $s->name : '' }}{{ $s->role ? ', ' . $s->role : '' }}</option>@endforeach</select></div>
            <div class="field"><label for="b_target">Target</label><input class="input mono @error('target') is-err @enderror" id="b_target" name="target" maxlength="255" value="{{ old('target', $e?->target) }}" placeholder="kosong = ikut subnet"><x-field-error name="target"/></div>
        </div>
        <div class="row r4">
            <div class="field"><label for="b_td">Total turun (Mbps)</label><input class="input @error('total_down') is-err @enderror" type="number" step="0.1" min="0" id="b_td" name="total_down" value="{{ old('total_down', $e ? $e->total_down / 1000 : 0) }}"><x-field-error name="total_down"/></div>
            <div class="field"><label for="b_tu">Total naik (Mbps)</label><input class="input" type="number" step="0.1" min="0" id="b_tu" name="total_up" value="{{ old('total_up', $e ? $e->total_up / 1000 : 0) }}"></div>
            <div class="field"><label for="b_ud">Per pengguna turun</label><input class="input" type="number" step="0.1" min="0" id="b_ud" name="user_down" value="{{ old('user_down', $e ? $e->user_down / 1000 : 0) }}"></div>
            <div class="field"><label for="b_uu">Per pengguna naik</label><input class="input" type="number" step="0.1" min="0" id="b_uu" name="user_up" value="{{ old('user_up', $e ? $e->user_up / 1000 : 0) }}"></div>
        </div>
        <div class="field"><label for="b_note">Catatan</label><input class="input" id="b_note" name="note" maxlength="255" value="{{ old('note', $e?->note) }}"></div>
        <p class="hint muted" style="margin:0">Angka 0 berarti tanpa batas. Per pengguna hanya dipakai untuk cara PCQ. Paket hanya menghasilkan skrip, tidak ada yang berubah di router.</p>
        <div class="form-foot">@if($edit || $pre)<a class="btn" href="{{ route('bandwidth.index') }}">Batal</a>@endif<button class="btn primary">{{ $edit ? 'Simpan paket' : 'Buat paket' }}</button></div>
    </form>
</div></section>
@endif
@endsection
