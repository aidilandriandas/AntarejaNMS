@extends('layouts.app')
@section('title', 'Cek layanan')
@section('content')
@php($states = \App\Models\ServiceCheck::STATES)
@php($beatLbl = ['up' => 'normal', 'slow' => 'lambat', 'down' => 'gagal'])
@php($upTone = fn ($v) => $v === null ? '' : ($v >= 99.5 ? 'ok' : ($v >= 95 ? 'warn' : 'crit')))
@php($pctTxt = fn ($v) => $v === null ? 'tidak ada' : str_replace('.', ',', rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.')) . '%')
@php($f = request()->only(['q', 'status']))
<div class="page-head">
    <div><h1>Cek layanan</h1><p>Memeriksa aplikasinya, bukan hanya perangkatnya: halaman web, port TCP, dan server DNS, dari server ANTAREJA. Gagal dua kali berturut-turut menjadi problem.</p></div>
    @can('manage-devices')<div class="actions"><a class="btn primary" href="{{ route('checks.create') }}"><x-icon name="plus"/>Tambah cek</a></div>@endcan
</div>

@if($checks->isEmpty() && ! array_filter($f))
    <section class="card"><div class="empty">Belum ada cek layanan. Contoh yang berguna: halaman login FMS/dispatch, port database server aplikasi, server DNS kantor, portal VPN, controller UniFi.</div></section>
@else
<div class="mon" data-mon>
    {{-- Daftar cek --}}
    <aside class="mon-list card">
        <form method="get" action="{{ route('checks.index') }}" class="mon-search">
            <input class="input" type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Cari nama, alamat, atau perangkat" aria-label="Cari cek">
            @if(isset($f['status']))<input type="hidden" name="status" value="{{ $f['status'] }}">@endif
        </form>
        <div class="mon-filter" role="group" aria-label="Saring status">
            <a class="{{ empty($f['status']) ? 'on' : '' }}" href="{{ route('checks.index', array_diff_key($f, ['status' => 1])) }}">Semua <b>{{ $counts->sum() }}</b></a>
            <a class="{{ ($f['status'] ?? '') === 'down' ? 'on' : '' }}" href="{{ route('checks.index', array_merge($f, ['status' => 'down'])) }}"><i class="dot down"></i>Gagal <b>{{ $counts['down'] ?? 0 }}</b></a>
            <a class="{{ ($f['status'] ?? '') === 'slow' ? 'on' : '' }}" href="{{ route('checks.index', array_merge($f, ['status' => 'slow'])) }}"><i class="dot problem"></i>Lambat <b>{{ $counts['slow'] ?? 0 }}</b></a>
            <a class="{{ ($f['status'] ?? '') === 'up' ? 'on' : '' }}" href="{{ route('checks.index', array_merge($f, ['status' => 'up'])) }}"><i class="dot up"></i>Normal <b>{{ $counts['up'] ?? 0 }}</b></a>
        </div>
        <div class="mon-items">
        @forelse($checks as $c)
            @php($u = $up24[$c->id] ?? null)
            <a class="mon-item {{ $sel && $sel->id === $c->id ? 'on' : '' }} {{ $c->enabled ? '' : 'off' }}" href="{{ route('checks.index', array_merge($f, ['cek' => $c->id])) }}" @if($sel && $sel->id === $c->id) aria-current="true" @endif>
                <span class="mon-pct {{ $c->enabled ? $upTone($u) : '' }}" title="Uptime 24 jam">{{ $c->enabled ? ($u === null ? 'baru' : $pctTxt($u)) : 'jeda' }}</span>
                <span class="mon-name"><b>{{ $c->name }}</b><small>{{ $c->target() }}</small></span>
                <span class="beats sm" aria-hidden="true">@foreach($beats[$c->id] ?? [] as $b)<i class="beat {{ $b['s'] ?? 'none' }}"></i>@endforeach</span>
            </a>
        @empty
            <div class="empty">Tidak ada cek yang cocok.</div>
        @endforelse
        </div>
        @if($certSoon)<p class="mon-note txt-warn"><x-icon name="alert"/>{{ $certSoon }} sertifikat habis kurang dari 30 hari.</p>@endif
    </aside>

    {{-- Detail cek terpilih --}}
    @if($sel)
    @php([$lbl, $tone] = $states[$sel->status])
    <section class="mon-detail">
        <div class="mon-head">
            <div>
                <h2>{{ $sel->name }} @if(! $sel->enabled)<span class="badge">nonaktif</span>@else<span class="badge {{ $tone }}">{{ $lbl }}</span>@endif</h2>
                <p><span class="badge plain">{{ $sel->typeLabel() }}</span>
                    @if($sel->type === 'http' && $sel->url)<a class="mono" href="{{ $sel->url }}" target="_blank" rel="noopener noreferrer">{{ $sel->url }}</a>@else<span class="mono">{{ $sel->target() }}</span>@endif
                    <span class="muted">di <a href="{{ route('devices.show', $sel->device) }}">{{ $sel->device->name }}</a>{{ $sel->device->site ? ', ' . $sel->device->site->code : '' }}</span></p>
            </div>
            @can('manage-devices')
            <div class="row-actions">
                <form method="post" action="{{ route('checks.run', $sel) }}">@csrf<button class="btn"><x-icon name="refresh"/>Uji sekarang</button></form>
                <a class="btn" href="{{ route('checks.edit', $sel) }}"><x-icon name="edit"/>Ubah</a>
            </div>
            @endcan
        </div>

        @if($sel->status !== 'up' && $sel->last_error)
            <div class="alert {{ $sel->status === 'down' ? 'error' : 'warn' }}"><x-icon name="alert"/><span>{{ $sel->last_error }}
                @if($sel->type === 'http' && str_starts_with((string) $sel->url, 'http://') && str_contains($sel->last_error, '400'))
                    <br><b>Kemungkinan penyebab:</b> port ini memakai HTTPS (mis. controller UniFi di 8443), tapi alamatnya ditulis <span class="mono">http://</span>. Ubah alamat jadi <span class="mono">{{ preg_replace('#^http://#', 'https://', $sel->url) }}</span>, dan matikan <b>Periksa sertifikat</b> bila sertifikatnya buatan sendiri.
                @endif</span></div>
        @endif

        <div class="card mon-card">
            @php($bs = $detail['beats'])
            <div class="beats lg" role="img" aria-label="Riwayat {{ count($bs) }} cek terakhir: {{ collect($bs)->where('s', 'down')->count() }} gagal, {{ collect($bs)->where('s', 'slow')->count() }} lambat">
                @foreach($bs as $b)<i class="beat {{ $b['s'] ?? 'none' }}" title="{{ date('d/m H.i', $b['t']) }}, {{ $b['s'] ? $beatLbl[$b['s']] : 'tidak ada data' }}{{ $b['ms'] !== null ? ', ' . \App\Support\Fmt::ms($b['ms']) : '' }}"></i>@endforeach
            </div>
            <div class="beats-axis"><span>{{ $bs ? date('H.i', $bs[0]['t']) : '' }}</span><span>{{ count($bs) }} cek terakhir, tiap {{ \App\Models\ServiceCheck::INTERVALS[$sel->interval_s] ?? $sel->interval_s . ' detik' }}</span><span>sekarang</span></div>
        </div>

        <div class="mon-stats">
            <div><span class="lbl">Respons terakhir</span><b>{{ $sel->last_ms !== null && $sel->status !== 'down' ? \App\Support\Fmt::ms($sel->last_ms) : 'tidak ada' }}</b><small>{{ $sel->last_at?->diffForHumans() ?? 'belum pernah' }}</small></div>
            <div><span class="lbl">Rata-rata respons</span><b>{{ $detail['avg24'] !== null ? \App\Support\Fmt::ms($detail['avg24']) : 'tidak ada' }}</b><small>24 jam{{ $sel->slow_ms ? ', ambang ' . $sel->slow_ms . ' ms' : '' }}</small></div>
            <div><span class="lbl">Uptime</span><b class="txt-{{ $upTone($detail['up24']) }}">{{ $pctTxt($detail['up24']) }}</b><small>24 jam</small></div>
            <div><span class="lbl">Uptime</span><b class="txt-{{ $upTone($detail['up30']) }}">{{ $pctTxt($detail['up30']) }}</b><small>30 hari</small></div>
            <div><span class="lbl">Sertifikat</span>
                @if($sel->cert_expires_at)@php($left = $sel->certDaysLeft())<b class="{{ $left < ($sel->cert_warn_days ?? 14) ? 'txt-warn' : '' }}">{{ $left < 0 ? 'habis' : $left . ' hari' }}</b><small>sampai {{ $sel->cert_expires_at->format('d/m/Y') }}</small>
                @else<b class="muted">tidak ada</b><small>{{ $sel->type === 'http' ? 'bukan HTTPS' : 'bukan HTTP' }}</small>@endif</div>
        </div>

        <div class="card mon-card">
            <div class="hd"><h2>Waktu respons</h2><span class="sub">24 jam</span></div>
            <div class="bd"><div class="chart" data-mon-chart data-series='@json($detail['chart'])' data-slow="{{ $sel->slow_ms }}"></div></div>
        </div>

        <div class="card mon-card">
            <div class="hd"><h2>Riwayat status</h2><span class="sub">perubahan terakhir</span></div>
            <div class="bd flush">
            @if($detail['events']->isEmpty())
                <div class="empty">Belum ada perubahan status. Status {{ strtolower($lbl) }} sejak {{ $sel->status_changed_at?->format('d/m/Y H.i') ?? 'cek dibuat' }}.</div>
            @else
                <table class="t"><tbody>
                @foreach($detail['events'] as $e)
                    @php([$el, $et] = \App\Models\DeviceEvent::KINDS[$e->kind])
                    <tr><td style="width:120px"><span class="badge {{ $et }}">{{ $el }}</span></td>
                        <td>{{ \Illuminate\Support\Str::after($e->message, ': ') !== $e->message ? \Illuminate\Support\Str::after($e->message, ': ') : $e->message }}</td>
                        <td class="right nowrap muted">{{ \Illuminate\Support\Carbon::parse($e->at)->format('d/m H.i') }}</td></tr>
                @endforeach
                </tbody></table>
            @endif
            </div>
        </div>
    </section>
    @endif
</div>
@endif
@endsection
