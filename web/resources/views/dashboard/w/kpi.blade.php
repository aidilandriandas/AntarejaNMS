{{-- Papan kondisi jaringan: satu kalimat status, satu bar proporsi perangkat, lalu rincian yang bisa diklik. --}}
@php($judged = $counts->up + $counts->down)
@php($tone = $counts->down ? 'crit' : ($counts->snmp_fail ? 'warn' : 'ok'))
<section class="health {{ $tone }}">
    <div class="health-say">
        @if($counts->total === 0)
            <h2>Belum ada perangkat dipantau</h2>
        @elseif($counts->down)
            <h2><b>{{ $counts->down }}</b> perangkat tidak menjawab</h2>
        @else
            <h2>Semua perangkat menjawab</h2>
        @endif
        <p>{{ $counts->up }} online dari {{ $counts->total }} perangkat aktif{{ $disabled ? ', ' . $disabled . ' dinonaktifkan' : '' }}.
            @if($availability !== null) Ketersediaan saat ini <b>{{ number_format($availability, $availability == 100 ? 0 : 2, ',', '.') }}%</b>.@endif</p>
    </div>
    @if($counts->total)
    <div class="health-bar" role="img" aria-label="{{ $counts->up }} online, {{ $counts->down }} down, {{ $counts->unknown }} menunggu">
        @if($counts->up)<span class="ok" style="flex-grow:{{ $counts->up }}"></span>@endif
        @if($counts->down)<span class="crit" style="flex-grow:{{ $counts->down }}"></span>@endif
        @if($counts->unknown)<span class="off" style="flex-grow:{{ $counts->unknown }}"></span>@endif
    </div>
    @endif
    <nav class="health-keys" aria-label="Rincian status perangkat">
        <a href="{{ route('devices.index', ['status' => 'up']) }}"><i class="ok"></i><b>{{ $counts->up }}</b> online</a>
        <a href="{{ route('devices.index', ['status' => 'down']) }}"><i class="crit"></i><b>{{ $counts->down }}</b> down</a>
        <a href="{{ route('devices.index', ['status' => 'unknown']) }}"><i class="off"></i><b>{{ $counts->unknown }}</b> menunggu</a>
        <a href="{{ route('devices.index', ['status' => 'snmp_fail']) }}" title="Ping jalan, data detail tidak terbaca"><i class="warn"></i><b>{{ $counts->snmp_fail }}</b> SNMP gagal</a>
    </nav>
</section>
