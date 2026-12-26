<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Global view | ANTAREJA NMS</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" href="/brand/favicon-32.png">
    @vite(['resources/css/app.css', 'resources/css/noc.css', 'resources/css/globalview.css', 'resources/js/globalview.js'])
</head>
<body class="noc-body gv-body">
<div class="gv" data-gv data-url="{{ route('globalview.data') }}" data-graph-url="{{ route('globalview.graphs') }}" data-dev-url="{{ url('perangkat') }}" data-login="{{ route('login') }}">
    <header class="n-head n-panel">
        <a class="brand" href="{{ route('dashboard') }}" title="Kembali ke aplikasi"><img class="mark" src="/brand/logo.png" alt="" width="34" height="34"><span><b>Global view</b><small>ANTAREJA NMS</small></span></a>
        <span class="n-spacer"></span>
        <span class="n-live" data-live title="Problem dan ping dimuat tiap 15 detik, grafik tiap menit"><i></i><span>Live</span></span>
        <select class="n-select" data-range aria-label="Rentang grafik">
            @foreach($ranges as $r)<option value="{{ $r }}" @selected($r === '3h')>{{ str_replace(['h'], [' jam'], $r) }}</option>@endforeach
        </select>
        @can('manage-devices')<a class="n-btn" href="{{ route('globalview.edit') }}"><x-icon name="wrench"/><span>Atur isi</span></a>@endcan
        <a class="n-btn" href="{{ route('noc') }}"><x-icon name="monitor"/><span>Layar NOC</span></a>
        <div class="n-clock"><b data-clock>--.--.--</b><small data-date></small></div>
        <button type="button" class="n-btn" data-fs title="Layar penuh (F)" aria-label="Layar penuh"><x-icon name="expand"/></button>
    </header>

    <section class="n-panel gv-problems">
        <h2>Problem terkini <b data-prob-n></b></h2>
        <div class="gv-scroll"><table class="gv-ptable"><thead><tr><th>Waktu</th><th>Perangkat</th><th>Problem</th><th>Durasi</th></tr></thead><tbody data-problems></tbody></table></div>
    </section>

    <section class="gv-tiles">
        <div class="n-panel gv-ping"><h2>Ping WAN</h2><div class="gv-tilegrid" data-ping></div></div>
        <div class="n-panel gv-up" data-up-panel><h2>Uptime</h2><div class="gv-uplist" data-uptime></div></div>
    </section>

    <section class="gv-graphs" data-graphs></section>
</div>
<div class="n-overlay" data-overlay hidden><div><b>Sesi berakhir</b>Login ulang (centang "Ingat saya") untuk melanjutkan Global view.<br><br><a href="{{ route('login') }}">Login</a></div></div>
</body>
</html>
