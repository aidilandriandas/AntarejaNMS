@extends('layouts.app')
@section('title', 'Atur web')
@section('content')
<div class="page-head">
    <div><div class="crumbs"><a href="{{ route('launcher') }}">Dashboard</a> / Atur web</div><h1>Atur web</h1>
        <p>Tombol web yang tampil di Dashboard untuk semua pengguna. Urutan kecil tampil lebih dulu.</p></div>
    <div class="actions"><a class="btn primary" href="{{ route('launcher.links.create') }}"><x-icon name="plus"/>Tambah web</a></div>
</div>
<section class="card"><div class="bd flush">
    @if($links->isEmpty())<div class="empty">Belum ada web.</div>@else
    <div class="table-wrap"><table class="t">
        <thead><tr><th>Urutan</th><th>Nama</th><th>Alamat</th><th>Buka</th><th></th></tr></thead>
        <tbody>
        @foreach($links as $link)
            <tr>
                <td class="mono">{{ $link->sort }}</td>
                <td class="name"><span class="app-dot c-{{ $link->color }}"></span>{{ $link->name }}@if($link->description)<small>{{ $link->description }}</small>@endif</td>
                <td class="mono"><a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ $link->url }}</a></td>
                <td>{{ $link->new_tab ? 'Tab baru' : 'Tab ini' }}</td>
                <td class="row-actions">
                    <a class="btn sm" href="{{ route('launcher.links.edit', $link) }}"><x-icon name="edit"/>Ubah</a>
                    <form method="post" action="{{ route('launcher.links.destroy', $link) }}" data-confirm="Hapus tombol {{ $link->name }} dari Dashboard?">@csrf @method('DELETE')
                        <button class="btn sm danger"><x-icon name="trash"/>Hapus</button></form>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</div></section>
@endsection
