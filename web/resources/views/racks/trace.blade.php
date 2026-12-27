@extends('layouts.app')
@section('title', 'Lacak kabel ' . ($c->label ?: '#' . $c->id))
@section('content')
<div class="crumbs"><a href="{{ route('cables.index') }}">Kabel</a> / Lacak {{ $c->label ?: '#' . $c->id }}</div>
<div class="page-head"><div><h1>Jalur kabel {{ $c->label ?: '#' . $c->id }}</h1>
    <p>{{ count($path) }} kabel dari ujung ke ujung{{ count($path) > 1 ? ', lewat ' . (count($path) - 1) . ' patch panel' : '' }}.</p></div></div>
<section class="card"><div class="bd">
    <ol class="trace">
    @foreach($path as $i => $seg)
        @if($i === 0)
            @php($n = $names[$seg['from'][0] . ':' . $seg['from'][1]] ?? null)
            <li class="node {{ $seg['from'][0] === 'i' ? 'pass' : 'end' }}">@if($n)<a href="{{ $n->url }}">{{ $n->name }}</a>@else<span class="muted">dihapus</span>@endif <span class="mono">port {{ $seg['from'][2] }}</span>
                @if($n && ! empty($n->rack_name))<small class="muted">{{ $n->rack_name }}</small>@endif</li>
        @endif
        <li class="wire {{ $seg['cable']->id === $c->id ? 'this' : '' }} {{ $seg['cable']->status }}">
            <span>{{ $seg['cable']->label ?: '#' . $seg['cable']->id }}</span>
            <small>{{ \App\Services\Cabling::TYPES[$seg['cable']->type] ?? '' }}{{ $seg['cable']->color ? ', ' . $seg['cable']->color : '' }}{{ $seg['cable']->length_m ? ', ' . (float) $seg['cable']->length_m . ' m' : '' }}{{ $seg['cable']->status !== 'connected' ? ', ' . \App\Services\Cabling::STATUS[$seg['cable']->status] : '' }}</small>
        </li>
        @php($n = $names[$seg['to'][0] . ':' . $seg['to'][1]] ?? null)
        <li class="node {{ $loop->last ? 'end' : 'pass' }}">@if($n)<a href="{{ $n->url }}">{{ $n->name }}</a>@else<span class="muted">dihapus</span>@endif <span class="mono">port {{ $seg['to'][2] }}</span>
            @if($n && ! empty($n->rack_name))<small class="muted">{{ $n->rack_name }}</small>@endif
            @if($loop->last && $seg['to'][0] === 'i' && ($n->kind ?? '') === 'patch')<small class="txt-warn" style="display:block">Sisi lain port patch panel ini belum dicatat.</small>@endif</li>
    @endforeach
    </ol>
</div></section>
@endsection
