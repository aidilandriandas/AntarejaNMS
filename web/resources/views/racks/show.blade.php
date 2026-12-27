@extends('layouts.app')
@section('title', 'Rak ' . $r->name)
@section('content')
@php($can = auth()->user()->can('manage-devices'))
<div class="crumbs"><a href="{{ route('racks.index') }}">Rak</a> / {{ $r->name }}</div>
<div class="page-head">
    <div><h1>{{ $r->name }}</h1><p>{{ $r->u_height }}U{{ $r->site ? ', ' . $r->site . ' (' . $r->site_name . ')' : '' }}{{ $r->location ? ', ' . $r->location : '' }}{{ $r->note ? ', ' . $r->note : '' }}</p></div>
    <div class="actions">@if($can)<a class="btn" href="{{ route('racks.index', ['ubah' => $r->id]) }}"><x-icon name="edit"/>Ubah rak</a>@endif</div>
</div>

<div class="grid g-main">
<section class="card"><div class="hd"><h2>Tampak rak</h2>
    <span class="legend"><i style="background:var(--color-ok)"></i>Perangkat up <i style="background:var(--color-crit)"></i>Down <i style="background:var(--color-info)"></i>Item pasif</span></div>
    <div class="bd">
    <div class="rack-wrap">
    @foreach(['front' => 'Depan', 'rear' => 'Belakang'] as $face => $faceLabel)
        <div class="rack-col">
            <div class="rack-title">{{ $faceLabel }}</div>
            <table class="rack" aria-label="Rak {{ $r->name }} tampak {{ strtolower($faceLabel) }}">
                <tbody>
                @php($skip = 0)
                @for($u = $r->u_height; $u >= 1; $u--)
                    <tr>
                        <th scope="row" class="ru">{{ $u }}</th>
                        @if($skip > 0)
                            @php($skip--)
                        @elseif(isset($faces[$face][$u]))
                            @php($o = $faces[$face][$u])
                            @php($skip = $o->h - 1)
                            <td rowspan="{{ $o->h }}" class="slot {{ $o->t === 'd' ? 'dev ' . ($o->status === 'down' ? 'down' : ($o->status === 'up' ? 'up' : 'unk')) : 'item ' . ($o->kind ?? '') }}" style="--h:{{ $o->h }}">
                                @if($o->t === 'd')<a href="{{ route('devices.show', $o->id) }}">{{ $o->name }}</a>@else<span>{{ $o->name }}</span>@endif
                                <small>{{ $o->sub }}{{ $o->h > 1 ? ', ' . $o->h . 'U' : '' }}</small>
                            </td>
                        @else
                            <td class="slot empty"></td>
                        @endif
                    </tr>
                @endfor
                </tbody>
            </table>
        </div>
    @endforeach
    </div>
    </div>
</section>

<div class="stack">
    <section class="card"><div class="hd"><h2>Isi rak</h2><span class="sub">{{ $devices->count() }} perangkat, {{ $items->count() }} item</span></div><div class="bd flush">
        @if($devices->isEmpty() && $items->isEmpty())<div class="empty">Rak masih kosong.</div>@else
        <table class="t"><tbody>
            @foreach($devices as $d)
                <tr><td class="num mono">{{ $d->rack_u ? 'U' . $d->rack_u : '' }}</td>
                    <td class="name"><a href="{{ route('devices.show', $d->id) }}">{{ $d->name }}</a><small>{{ $d->host }}, {{ $d->rack_height }}U, {{ $d->rack_face === 'rear' ? 'belakang' : 'depan' }}</small></td>
                    <td class="right nowrap"><a class="btn sm" href="{{ route('cables.index', ['perangkat' => $d->id]) }}">Kabel</a>
                        @if($can)<form method="post" action="{{ route('racks.unmount', [$r->id, $d->id]) }}" class="inline-form" data-confirm="Lepas {{ $d->name }} dari rak ini?">@csrf @method('DELETE')<button class="btn sm" aria-label="Lepas {{ $d->name }}"><x-icon name="x"/></button></form>@endif</td></tr>
            @endforeach
            @foreach($items as $i)
                <tr><td class="num mono">{{ $i->u ? 'U' . $i->u : '' }}</td>
                    <td class="name">{{ $i->name }}<small>{{ \App\Services\Cabling::ITEM_KINDS[$i->kind] }}{{ $i->ports ? ', ' . $i->ports . ' port' : '' }}, {{ $i->height }}U, {{ $i->face === 'rear' ? 'belakang' : 'depan' }}{{ $i->note ? ', ' . $i->note : '' }}</small></td>
                    <td class="right nowrap">@if($can)<a class="btn sm" href="{{ route('cables.index', ['a' => 'i:' . $i->id, 'tambah' => 1]) }}">Kabel</a>
                        <form method="post" action="{{ route('racks.items.destroy', [$r->id, $i->id]) }}" class="inline-form" data-confirm="Hapus {{ $i->name }} beserta kabelnya?">@csrf @method('DELETE')<button class="btn sm" aria-label="Hapus {{ $i->name }}"><x-icon name="trash"/></button></form>@endif</td></tr>
            @endforeach
        </tbody></table>@endif
    </div></section>

    @if($can)
    <section class="card"><div class="hd"><h2>Pasang perangkat</h2></div><div class="bd">
        <form method="post" action="{{ route('racks.mount', $r->id) }}" class="form">@csrf
            <div class="field"><label for="m_dev">Perangkat</label><select class="input @error('device_id') is-err @enderror" id="m_dev" name="device_id" required>
                <option value="">pilih perangkat</option>@foreach($free as $d)<option value="{{ $d->id }}" @selected((int) old('device_id') === $d->id)>{{ $d->name }} ({{ $d->host }})</option>@endforeach</select><x-field-error name="device_id"/></div>
            <div class="row r3">
                <div class="field"><label for="m_u">U terbawah</label><input class="input @error('u') is-err @enderror" type="number" min="1" max="{{ $r->u_height }}" id="m_u" name="u" value="{{ old('u') }}" placeholder="kosong = tanpa posisi"></div>
                <div class="field"><label for="m_h">Tinggi U</label><input class="input" type="number" min="1" max="20" id="m_h" name="height" value="{{ old('height', 1) }}" required></div>
                <div class="field"><label for="m_f">Sisi</label><select class="input" id="m_f" name="face"><option value="front">Depan</option><option value="rear">Belakang</option></select></div>
            </div>
            <x-field-error name="u"/>
            <button class="btn sm primary">Pasang</button>
        </form>
    </div></section>

    <section class="card"><div class="hd"><h2>Tambah item pasif</h2></div><div class="bd">
        <form method="post" action="{{ route('racks.items.store', $r->id) }}" class="form">@csrf
            <div class="row">
                <div class="field"><label for="i_name">Nama</label><input class="input @error('name') is-err @enderror" id="i_name" name="name" maxlength="64" value="{{ old('name') }}" placeholder="mis. PP-01" required><x-field-error name="name"/></div>
                <div class="field"><label for="i_kind">Jenis</label><select class="input" id="i_kind" name="kind">@foreach(\App\Services\Cabling::ITEM_KINDS as $k => $v)<option value="{{ $k }}" @selected(old('kind', 'patch') === $k)>{{ $v }}</option>@endforeach</select></div>
            </div>
            <div class="row r3">
                <div class="field"><label for="i_u">U terbawah</label><input class="input" type="number" min="1" max="{{ $r->u_height }}" id="i_u" name="u" value="{{ old('u') }}"></div>
                <div class="field"><label for="i_h">Tinggi U</label><input class="input" type="number" min="1" max="20" id="i_h" name="height" value="{{ old('height', 1) }}" required></div>
                <div class="field"><label for="i_p">Jumlah port</label><input class="input" type="number" min="1" max="288" id="i_p" name="ports" value="{{ old('ports', 24) }}"></div>
            </div>
            <div class="field"><label for="i_f">Sisi</label><select class="input" id="i_f" name="face"><option value="front">Depan</option><option value="rear">Belakang</option></select></div>
            <button class="btn sm">Tambah item</button>
        </form>
    </div></section>
    @endif
</div>
</div>

<section class="card" style="margin-top:var(--space-lg)"><div class="hd"><h2>Kabel di rak ini</h2><span class="sub">{{ $cables->count() }}</span>
    @if($can)<span class="hd-actions"><a class="btn sm primary" href="{{ route('cables.index', ['tambah' => 1]) }}"><x-icon name="plus"/>Catat kabel</a></span>@endif</div>
    <div class="bd flush">
    @if($cables->isEmpty())<div class="empty">Belum ada kabel tercatat untuk isi rak ini.</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Kabel</th><th>Ujung A</th><th>Ujung B</th><th>Status</th><th></th></tr></thead>
        <tbody>@foreach($cables as $c)@include('racks._cable_row')@endforeach</tbody>
    </table></div>@endif
    </div>
</section>
@endsection
