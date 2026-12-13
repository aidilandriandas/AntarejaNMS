@extends('layouts.app')
@section('title', 'Info operasional')
@section('content')
<div class="page-head">
    <div><div class="crumbs"><a href="{{ route('launcher') }}">Dashboard</a> / <a href="{{ route('cc') }}">Command Center</a> / Info operasional</div>
        <h1>Info operasional</h1>
        <p>Tampil di layar Command Center selama berlaku dan 24 jam sebelum mulai. Blasting yang mulai dalam 60 menit muncul sebagai hitung mundur di bagian atas layar.</p></div>
    <div class="actions">
        <a class="btn" href="{{ route('cc') }}" target="_blank" rel="noopener"><x-icon name="monitor"/>Buka layar</a>
        <a class="btn" href="{{ route('cc.notices.create', ['jenis' => 'blasting']) }}"><x-icon name="alert"/>Jadwal blasting</a>
        <a class="btn primary" href="{{ route('cc.notices.create') }}"><x-icon name="plus"/>Tambah info</a>
    </div>
</div>
<div class="seg" style="margin-bottom:var(--space-md)">
    <a class="btn sm {{ $tab === 'tayang' ? 'primary' : '' }}" href="{{ route('cc.notices.index') }}">Berlaku dan akan datang</a>
    <a class="btn sm {{ $tab === 'lewat' ? 'primary' : '' }}" href="{{ route('cc.notices.index', ['tab' => 'lewat']) }}">Sudah lewat</a>
</div>
<section class="card"><div class="bd flush">
    @if($notices->isEmpty())<div class="empty">{{ $tab === 'tayang' ? 'Tidak ada info yang tampil di layar.' : 'Belum ada info yang sudah lewat.' }}</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Jenis</th><th>Info</th><th>Waktu</th><th>Status</th><th></th></tr></thead>
        <tbody>
        @foreach($notices as $n)
            @php($ph = $n->phase())
            <tr>
                <td><span class="badge {{ $n->levelTone() }}">{{ $n->kindLabel() }}</span></td>
                <td class="name">{{ $n->title }}<small>{{ collect([$n->site?->code, $n->levelLabel(), $n->creator ? 'oleh ' . $n->creator->name : null])->filter()->implode(', ') }}</small></td>
                <td class="mono">{{ $n->starts_at->format('d/m H:i') }}{{ $n->ends_at ? ' s.d. ' . $n->ends_at->format(($n->ends_at->isSameDay($n->starts_at) ? '' : 'd/m ') . 'H:i') : ', tanpa batas' }}</td>
                <td>@if($ph === 'active')<span class="badge ok">Tayang</span>@elseif($ph === 'soon')<span class="badge info">{{ $n->starts_at->lte(now()->addDay()) ? 'Tayang, akan datang' : 'Terjadwal' }}</span>@else<span class="badge">Selesai</span>@endif</td>
                <td class="row-actions">
                    @if($ph !== 'done')
                        <form method="post" action="{{ route('cc.notices.finish', $n) }}" data-confirm="Akhiri {{ $n->kindLabel() }} &quot;{{ $n->title }}&quot; sekarang? Info hilang dari layar.">@csrf
                            <button class="btn sm"><x-icon name="check"/>Akhiri</button></form>
                    @endif
                    <a class="btn sm" href="{{ route('cc.notices.edit', $n) }}"><x-icon name="edit"/>Ubah</a>
                    <form method="post" action="{{ route('cc.notices.destroy', $n) }}" data-confirm="Hapus info ini?">@csrf @method('DELETE')
                        <button class="btn sm danger" aria-label="Hapus"><x-icon name="trash"/></button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div></section>
@include('partials.pager', ['p' => $notices])
@endsection
