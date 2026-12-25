@extends('layouts.app')
@section('title', 'Riwayat down')
@section('content')
<div class="page-head">
    <div><h1>Problem</h1><p>Riwayat down: kapan perangkat mulai down, jam berapa UP lagi, dan berapa lama down. Dicatat otomatis dari ping.</p></div>
    <div class="seg" role="tablist">
        <a class="btn sm" href="{{ route('problems.index') }}">Aktif ({{ $openCount }})</a>
        <a class="btn sm primary" href="{{ route('problems.downs') }}" aria-current="page">Riwayat down</a>
        <a class="btn sm" href="{{ route('problems.index', ['tab' => 'riwayat']) }}">Semua riwayat</a>
    </div>
</div>

<div class="kpis">
    <div class="kpi"><div class="lbl">Kejadian down</div><div class="val">{{ $stats['events'] }}</div><div class="note">{{ $from->format('d/m/Y') }} sampai {{ $to->format('d/m/Y') }}</div></div>
    <div class="kpi"><div class="lbl">Perangkat pernah down</div><div class="val">{{ $stats['devices'] }}</div></div>
    <a class="kpi {{ $stats['still'] ? 'crit' : '' }}" href="{{ route('problems.downs', array_merge(request()->query(), ['status' => 'down', 'page' => null])) }}"><div class="lbl">Masih down</div><div class="val">{{ $stats['still'] }}</div></a>
    <div class="kpi"><div class="lbl">Total lama down</div><div class="val" style="font-size:1.4rem">{{ $stats['total'] }}</div><div class="note">terlama {{ $stats['longest'] }}</div></div>
</div>

<section class="card">
    <form class="filters" method="get">
        <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Nama / IP perangkat" aria-label="Cari perangkat">
        <select class="input" name="site" aria-label="Site"><option value="">Semua site</option>
            @foreach($sites as $s)<option value="{{ $s->id }}" @selected((int) ($f['site'] ?? 0) === $s->id)>{{ $s->code }}</option>@endforeach</select>
        <select class="input" name="status" aria-label="Status"><option value="">Semua</option>
            <option value="down" @selected(($f['status'] ?? '') === 'down')>Masih down</option>
            <option value="up" @selected(($f['status'] ?? '') === 'up')>Sudah UP</option></select>
        <label class="field-inline">Dari <input class="input" type="date" name="dari" value="{{ $from->format('Y-m-d') }}"></label>
        <label class="field-inline">Sampai <input class="input" type="date" name="sampai" value="{{ $to->format('Y-m-d') }}"></label>
        <button class="btn sm">Terapkan</button>
        <a class="btn sm" href="{{ route('problems.downs.csv', request()->query()) }}"><x-icon name="download"/>Unduh CSV</a>
    </form>
    <div class="bd flush">
    @if($rows->isEmpty())
        <div class="empty"><x-icon name="check"/>Tidak ada perangkat down di rentang ini.</div>
    @else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Perangkat</th><th>Down</th><th>UP</th><th>Lama down</th><th>Keterangan</th></tr></thead>
        <tbody>
        @foreach($rows as $p)
            <tr class="{{ $p->resolved_at ? '' : 'is-down' }}">
                <td class="name">@if($p->device)<a href="{{ route('devices.show', $p->device) }}">{{ $p->device->name }}</a>@else{{ $p->title }}@endif
                    <small class="mono">{{ collect([$p->device?->host, $p->device?->site?->code])->filter()->implode(', ') }}</small></td>
                <td class="nowrap">{{ $p->started_at->format('d/m/Y') }}<div class="mono">{{ $p->started_at->format('H:i:s') }}</div></td>
                <td class="nowrap">@if($p->resolved_at){{ $p->resolved_at->format('d/m/Y') }}<div class="mono">{{ $p->resolved_at->format('H:i:s') }}</div>@else<span class="badge crit">Masih down</span>@endif</td>
                <td class="nowrap"><strong>{{ $p->durationHuman() }}</strong>@unless($p->resolved_at)<div class="muted" style="font-size:12px">sampai sekarang</div>@endunless</td>
                <td class="muted">{{ $p->suppressed ? $p->suppressed_note : '' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
    </div>
    @include('partials.pager', ['p' => $rows])
</section>
@endsection
