@extends('layouts.app')
@section('title', 'IPAM, VLAN')
@section('content')
@include('ipam._nav')
@php($ST = \App\Http\Controllers\IpamVlanController::STATUS)
@php($can = auth()->user()->can('manage-devices'))

<div class="kpis">
    <div class="kpi"><div class="lbl">VLAN terdaftar</div><div class="val">{{ $vlans->count() }}</div><div class="note">{{ $groups->count() }} grup</div></div>
    <div class="kpi"><div class="lbl">Terbaca di switch</div><div class="val">{{ $vlans->filter(fn ($v) => $v->switches->isNotEmpty())->count() }}</div><div class="note">dari yang terdaftar</div></div>
    <div class="kpi {{ $unregistered->isNotEmpty() ? 'warn' : '' }}"><div class="lbl">Belum terdaftar</div><div class="val">{{ $unregistered->count() }}</div><div class="note">ada di switch, belum dicatat</div></div>
    <div class="kpi {{ $vlans->filter(fn ($v) => $v->other_names->isNotEmpty())->isNotEmpty() ? 'warn' : '' }}"><div class="lbl">Nama beda</div><div class="val">{{ $vlans->filter(fn ($v) => $v->other_names->isNotEmpty())->count() }}</div><div class="note">nama di switch tidak sama</div></div>
</div>

<div class="grid g-main">
<section class="card"><div class="hd"><h2>VLAN terdaftar</h2>
    @if($can)<span class="hd-actions"><a class="btn sm primary" href="{{ route('ipam.vlans', ['tambah' => 1] + $f) }}" data-modal-open="vlan-modal"><x-icon name="plus"/>Daftarkan VLAN</a></span>@endif</div>
    <form class="filters" method="get">
        <select class="input" name="grup" aria-label="Grup"><option value="">Semua grup</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected((int) ($f['grup'] ?? 0) === $g->id)>{{ $g->name }}</option>@endforeach</select>
        <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Nomor atau nama" aria-label="Cari VLAN">
        <button class="btn sm">Terapkan</button>
    </form>
    <div class="bd flush">
    @if($vlans->isEmpty())
        <div class="empty">Belum ada VLAN terdaftar. Buat grup per site di samping, lalu klik <b>Daftarkan VLAN</b>, atau daftarkan sekaligus dari VLAN yang terbaca di switch.</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr><th class="num">VID</th><th>Nama</th><th>Status</th><th>Subnet</th><th>Di switch</th>@if($can)<th></th>@endif</tr></thead>
        <tbody>@foreach($vlans as $v)
            <tr class="{{ $v->status === 'deprecated' ? 'is-off' : '' }}">
                <td class="num mono">{{ $v->vid }}</td>
                <td class="name">{{ $v->name }}<small>{{ $v->grp ?? 'tanpa grup' }}{{ $v->role ? ', ' . $v->role : '' }}{{ $v->note ? ', ' . $v->note : '' }}</small>
                    @if($v->other_names->isNotEmpty())<small class="txt-warn" style="display:block">di switch: {{ $v->other_names->implode(', ') }}</small>@endif</td>
                <td><span class="badge plain {{ ['active' => 'ok', 'reserved' => 'info', 'deprecated' => 'muted'][$v->status] ?? '' }}">{{ $ST[$v->status] ?? $v->status }}</span></td>
                <td>@forelse($v->subnets as $s)<a class="mono" href="{{ route('ipam.show', $s->id) }}" style="display:block">{{ $s->cidr }}</a>@empty<span class="muted">belum ada</span>@endforelse</td>
                <td>@if($v->switches->isEmpty())<span class="{{ $v->status === 'active' ? 'txt-warn' : 'muted' }}">tidak terbaca</span>@else{{ $v->switches->count() }} switch<small class="muted" style="display:block">{{ $v->switches->take(3)->pluck('device')->implode(', ') }}{{ $v->switches->count() > 3 ? ', dan lainnya' : '' }}</small>@endif</td>
                @if($can)<td class="right nowrap"><a class="btn sm" href="{{ route('ipam.vlans', ['ubah' => $v->id] + $f) }}" aria-label="Ubah VLAN {{ $v->vid }}"><x-icon name="edit"/></a>
                    <form method="post" action="{{ route('ipam.vlans.destroy', $v->id) }}" class="inline-form" data-confirm="Hapus VLAN {{ $v->vid }} {{ $v->name }} dari daftar?">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus VLAN {{ $v->vid }}"><x-icon name="trash"/></button></form></td>@endif
            </tr>
        @endforeach</tbody>
    </table></div>
    @endif
    </div>
</section>

<div class="stack">
    <section class="card"><div class="hd"><h2>Grup VLAN</h2></div><div class="bd flush">
        @if($groups->isEmpty())<div class="empty">Belum ada grup. Biasanya satu grup per site, karena nomor VLAN boleh sama di site berbeda.</div>@else
        <table class="t"><tbody>@foreach($groups as $g)
            <tr><td class="name"><a href="{{ route('ipam.vlans', ['grup' => $g->id]) }}">{{ $g->name }}</a><small>{{ $g->site ?? 'semua site' }}{{ $g->note ? ', ' . $g->note : '' }}</small></td>
                <td class="num">{{ $vlans->where('group_id', $g->id)->count() ?: '' }}</td>
                @if($can)<td class="right"><form method="post" action="{{ route('ipam.vlans.groups.destroy', $g->id) }}" data-confirm="Hapus grup {{ $g->name }} beserta semua VLAN di dalamnya?">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus grup {{ $g->name }}"><x-icon name="trash"/></button></form></td>@endif</tr>
        @endforeach</tbody></table>@endif
    </div>
    @if($can)
    <div class="bd" style="border-top:1px solid var(--color-rule)">
        <form method="post" action="{{ route('ipam.vlans.groups.store') }}" class="form">@csrf
            <div class="row">
                <div class="field"><label for="g_name">Grup baru</label><input class="input @error('name', 'grp') is-err @enderror" id="g_name" name="name" maxlength="64" placeholder="mis. VLAN CH 13" required></div>
                <div class="field"><label for="g_site">Site</label><select class="input" id="g_site" name="site_id"><option value="">semua site</option>@foreach($sites as $st)<option value="{{ $st->id }}">{{ $st->code }}</option>@endforeach</select></div>
            </div>
            <button class="btn sm">Buat grup</button>
        </form>
    </div>
    @endif
    </section>

    <section class="card"><div class="hd"><h2>Ada di switch, belum terdaftar</h2><span class="sub">{{ $unregistered->count() }}</span></div><div class="bd flush">
        @if($unregistered->isEmpty())<div class="empty">Semua VLAN yang terbaca di switch sudah terdaftar.</div>@else
        @if($can)<form method="post" action="{{ route('ipam.vlans.import') }}" id="vimport">@csrf</form>@endif
        <table class="t"><tbody>@foreach($unregistered as $u)
            <tr>@if($can)<td class="chk"><input type="checkbox" name="vids[]" value="{{ $u->vid }}" form="vimport" aria-label="Pilih VLAN {{ $u->vid }}" checked></td>@endif
                <td class="mono num">{{ $u->vid }}</td>
                <td class="name">{{ $u->name ?? 'tanpa nama' }}<small>{{ $u->switches->take(3)->pluck('device')->implode(', ') }}{{ $u->switches->count() > 3 ? ', dan lainnya' : '' }}</small></td></tr>
        @endforeach</tbody></table>
        @if($can)
        <div class="bd" style="border-top:1px solid var(--color-rule)"><div class="filters" style="padding:0">
            <select class="input" name="group_id" form="vimport" aria-label="Masukkan ke grup"><option value="">tanpa grup</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected((int) ($f['grup'] ?? 0) === $g->id)>{{ $g->name }}</option>@endforeach</select>
            <button class="btn sm primary" form="vimport">Daftarkan yang dicentang</button>
        </div><x-field-error name="vids"/></div>
        @endif
        @endif
    </div></section>
</div>
</div>

@if($can)
<x-modal id="vlan-modal" :title="$edit ? 'Ubah VLAN ' . $edit->vid : 'Daftarkan VLAN'" :open="(bool) ($edit || request('tambah') || $errors->hasAny(['vid', 'name']))" :close="route('ipam.vlans', $f)">
    <form method="post" action="{{ $edit ? route('ipam.vlans.update', $edit->id) : route('ipam.vlans.store') }}" class="form">@csrf @if($edit) @method('PUT') @endif
        <div class="row">
            <div class="field"><label for="vid">Nomor VLAN</label><input class="input mono @error('vid') is-err @enderror" type="number" min="1" max="4094" id="vid" name="vid" value="{{ old('vid', $edit?->vid) }}" required><x-field-error name="vid"/></div>
            <div class="field"><label for="vname">Nama</label><input class="input @error('name') is-err @enderror" id="vname" name="name" maxlength="64" value="{{ old('name', $edit?->name) }}" placeholder="mis. CCTV" required><x-field-error name="name"/></div>
        </div>
        <div class="row">
            <div class="field"><label for="vgroup">Grup</label><select class="input" id="vgroup" name="group_id"><option value="">tanpa grup</option>@foreach($groups as $g)<option value="{{ $g->id }}" @selected((int) old('group_id', $edit?->group_id ?? ($f['grup'] ?? 0)) === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
            <div class="field"><label for="vstatus">Status</label><select class="input" id="vstatus" name="status">@foreach($ST as $k => $l)<option value="{{ $k }}" @selected(old('status', $edit?->status ?? 'active') === $k)>{{ $l }}</option>@endforeach</select></div>
        </div>
        <div class="row">
            <div class="field"><label for="vrole">Peran</label><input class="input" id="vrole" name="role" list="vroles" maxlength="32" value="{{ old('role', $edit?->role) }}"></div>
            <div class="field"><label for="vnote">Catatan</label><input class="input" id="vnote" name="note" maxlength="255" value="{{ old('note', $edit?->note) }}"></div>
        </div>
        <datalist id="vroles">@foreach($roles as $r)<option value="{{ $r }}">@endforeach</datalist>
        <div class="form-foot"><a class="btn" href="{{ route('ipam.vlans', $f) }}" data-modal-cancel>Batal</a><button class="btn primary">{{ $edit ? 'Simpan' : 'Daftarkan' }}</button></div>
    </form>
</x-modal>
@endif
@endsection
