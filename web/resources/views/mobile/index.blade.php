@extends('layouts.app')
@section('title', 'Aplikasi Android')
@section('content')
<div class="page-head"><div><h1>Aplikasi Android</h1><p>Alarm keras di HP saat perangkat down, ACK langsung dari notifikasi, daftar problem dan riwayat down. Aplikasi tersambung langsung ke server ini, tanpa layanan luar.</p></div></div>
<div class="grid g-main">
<div class="stack">
    <section class="card"><div class="hd"><h2>Pasang di HP</h2></div><div class="bd stack">
        @if($apk)
            <p style="margin:0"><a class="btn primary" href="{{ route('mobile.download') }}"><x-icon name="download"/>Unduh APK versi {{ $apk->version }}</a>
                <span class="muted" style="font-size:12px;margin-left:8px">{{ $apk->size >= 1048576 ? round($apk->size / 1048576, 1) . ' MB' : max(1, round($apk->size / 1024)) . ' KB' }}, {{ $apk->source === 'bawaan' ? 'bawaan server' : 'diunggah admin' }}@if($apk->at), {{ \Illuminate\Support\Carbon::parse($apk->at)->timezone(config('app.timezone'))->format('d/m/Y H:i') }}@endif</span></p>
            <p class="muted" style="margin:0;font-size:12px">Alamat unduh untuk dibuka di browser HP: <code>{{ route('mobile.download') }}</code></p>
        @else
            <div class="alert warn"><div>Belum ada APK di server ini. APK ikut terpasang setelah <code>./antareja.sh update</code>{{ $admin ? ', atau unggah di kartu sebelah kanan.' : '. Minta admin memperbarui server.' }}</div></div>
        @endif
        <ol style="margin:0;padding-left:18px;line-height:1.7">
            <li>Buka alamat unduh di browser HP, lalu pasang. Bila diminta, izinkan pemasangan dari browser itu.</li>
            <li>Buka aplikasi ANTAREJA, isi alamat server <code>{{ $serverUrl }}</code>, username dan password yang sama dengan web (dan kode 2FA bila aktif).</li>
            <li>Bila muncul peringatan sertifikat, cocokkan sidik jari di bawah ini. Hanya tekan percaya bila sama persis.</li>
            <li>Izinkan notifikasi, matikan penghemat baterai untuk ANTAREJA, dan nyalakan <b>Siaga</b>. Tekan <b>Uji alarm</b> untuk mendengar bunyinya.</li>
        </ol>
        <div class="field"><label>Sidik jari sertifikat server (SHA-256)</label>
            @if($fingerprint)<code class="mono" style="word-break:break-all;font-size:12.5px">{{ $fingerprint }}</code>
            @else<p class="muted" style="margin:0;font-size:12px">Tidak terbaca dari web. Jalankan <code>./antareja.sh cek</code> di server untuk melihatnya.</p>@endif
        </div>
        <p class="muted" style="margin:0;font-size:12px">HP harus bisa menjangkau server ini (WiFi kantor atau VPN). Bila HP di luar jaringan, aplikasi memberi tahu bahwa server tidak terjangkau, dan alarm tidak bisa masuk sampai tersambung lagi.</p>
    </div></section>

    <section class="card"><div class="hd"><h2>{{ $admin ? 'HP yang login' : 'HP saya yang login' }}</h2></div><div class="bd flush">
        @if($sessions->isEmpty())
            <div class="empty">Belum ada HP yang login.</div>
        @else
        <div class="table-wrap"><table class="t">
            <thead><tr><th>HP</th>@if($admin)<th>Akun</th>@endif<th>Terakhir tersambung</th><th></th></tr></thead>
            <tbody>
            @foreach($sessions as $s)
                <tr>
                    <td class="name">{{ $s->device_name }}<small>{{ $s->app_version ? 'versi ' . $s->app_version . ', ' : '' }}login {{ \Illuminate\Support\Carbon::parse($s->created_at)->format('d/m/Y H:i') }}</small></td>
                    @if($admin)<td>{{ $s->user }}<small class="muted" style="display:block">{{ $s->username }}</small></td>@endif
                    <td>{{ $s->last_seen_at ? \Illuminate\Support\Carbon::parse($s->last_seen_at)->diffForHumans() : 'belum' }}<small class="muted" style="display:block">{{ $s->last_ip }}</small></td>
                    <td class="right"><form method="post" action="{{ route('mobile.revoke', $s->id) }}" data-confirm="Cabut login di {{ $s->device_name }}? HP itu berhenti menerima alarm sampai login ulang.">@csrf @method('DELETE')<button class="btn sm danger">Cabut</button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></section>
</div>
<aside class="stack">
    @if($admin)
    <section class="card"><div class="hd"><h2>Unggah APK manual</h2></div><div class="bd">
        <form method="post" action="{{ route('mobile.upload') }}" enctype="multipart/form-data" class="stack">@csrf
            <p class="muted" style="margin:0;font-size:12px">Biasanya tidak perlu: APK terbaru ikut terpasang setiap <code>./antareja.sh update</code>. Unggah di sini hanya bila ingin membagikan versi lain. APK unggahan dipakai bila versinya lebih baru dari APK bawaan.</p>
            <div class="field"><label for="apk-version">Versi</label><input class="input @error('version') is-err @enderror" id="apk-version" name="version" value="{{ old('version') }}" placeholder="1.0.5" required><x-field-error name="version"/></div>
            <div class="field"><label for="apk-file">File APK</label><input class="input @error('apk') is-err @enderror" type="file" id="apk-file" name="apk" accept=".apk,application/vnd.android.package-archive" required><x-field-error name="apk"/></div>
            <div><button class="btn primary sm">Unggah</button></div>
        </form>
    </div></section>
    @endif
    <section class="card"><div class="hd"><h2>Cara kerja alarm</h2></div><div class="bd" style="font-size:13.5px">
        <p style="margin-top:0">Saat Siaga menyala, aplikasi memeriksa server tiap 30 detik. Problem baru setingkat yang dipilih di aplikasi (bawaan High ke atas) membunyikan alarm memakai volume alarm HP, berulang sampai ditekan <b>ACK</b> atau <b>Diamkan</b>, atau sampai problemnya pulih atau di-ACK orang lain.</p>
        <p style="margin-bottom:0">Problem yang sedang maintenance tidak membunyikan alarm. Akun yang dibatasi site hanya menerima problem site-nya.</p>
    </div></section>
</aside>
</div>
@endsection
