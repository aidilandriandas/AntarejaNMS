<!DOCTYPE html>
<html lang="id" data-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Command Center | ANTAREJA NMS</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" href="/brand/favicon-32.png">
    @vite(['resources/css/app.css', 'resources/css/cc.css', 'resources/js/cc.js'])
</head>
<body class="cc-body">
<div class="cc" data-cc data-url="{{ route('cc.data') }}" data-login="{{ route('login') }}">
    <header class="cc-head">
        <a class="cc-brand" href="{{ route('launcher') }}" title="Kembali ke Dashboard"><img src="/brand/logo.png" alt="" width="40" height="40">
            <span><b>MINE COMMAND CENTER</b><small>ANTAREJA, pusat kendali operasi tambang</small></span></a>
        <div class="cc-alarm ok" data-alarm role="status" aria-live="polite"><x-icon name="shield"/><span>Memuat</span></div>
        <div class="cc-blast" data-blast hidden role="alert"></div>
        <span class="cc-spacer"></span>
        <span class="cc-oncall" data-oncall title="Yang sedang piket"></span>
        <span class="cc-live" data-live><i></i>Live</span>
        <div class="cc-clock"><b data-clock>--.--.--</b><small data-date></small></div>
        @can('manage-devices')<a class="cc-btn" href="{{ route('cc.notices.index') }}" title="Kelola info operasional"><x-icon name="edit"/><span>Info</span></a>@endcan
        <button type="button" class="cc-btn" data-fs title="Layar penuh (F)" aria-label="Layar penuh"><x-icon name="expand"/></button>
    </header>

    <section class="cc-kpis" data-kpis>
        <div class="cc-kpi" data-k="avail"><span class="lbl">Ketersediaan jaringan</span><b class="val">?</b><span class="sub"></span><span class="bar"><i></i></span></div>
        <div class="cc-kpi" data-k="dev"><span class="lbl">Perangkat online</span><b class="val">?</b><span class="sub"></span></div>
        <div class="cc-kpi" data-k="cam"><span class="lbl">CCTV normal</span><b class="val">?</b><span class="sub"></span></div>
        <div class="cc-kpi" data-k="radio"><span class="lbl">Link radio tersambung</span><b class="val">?</b><span class="sub"></span></div>
        <div class="cc-kpi" data-k="prob"><span class="lbl">Problem aktif</span><b class="val">?</b><span class="sub"></span></div>
        <div class="cc-kpi" data-k="inc"><span class="lbl">Insiden terbuka</span><b class="val">?</b><span class="sub"></span></div>
        <div class="cc-kpi" data-k="job"><span class="lbl">Job dikerjakan</span><b class="val">?</b><span class="sub"></span></div>
    </section>

    <section class="cc-areas cc-panel"><h2>Status area <small data-area-n></small></h2><ul data-areas></ul></section>

    <section class="cc-center">
        <div class="cc-panel cc-mapbox">
            <h2>Peta tambang</h2>
            @if($hasGeo)
                <div class="cc-map" data-geo data-url="{{ route('map.data') }}" data-pos-url="{{ route('map.position') }}" data-layers='@json($mapLayers)'></div>
            @else
                <div class="cc-nomap"><x-icon name="map-pin"/><span>Belum ada lokasi di peta. Isi koordinat site atau perangkat di menu <b>Peta lokasi</b> supaya peta tambang tampil di sini.</span></div>
            @endif
        </div>
        <div class="cc-panel cc-info"><h2>Info operasional <small data-info-n></small></h2><div class="cc-notices" data-notices></div></div>
    </section>

    <section class="cc-right">
        <div class="cc-panel cc-cctv"><h2>CCTV <small data-cam-page></small></h2><div class="cc-cams" data-cams></div></div>
        <div class="cc-panel cc-probs"><h2>Problem aktif <small data-prob-n></small></h2><ul data-problems></ul></div>
    </section>
</div>
<div class="cc-overlay" data-overlay hidden><div><b>Sesi berakhir</b>Login ulang (centang "Ingat saya") untuk melanjutkan Command Center.<br><br><a href="{{ route('login') }}">Login</a></div></div>
</body>
</html>
