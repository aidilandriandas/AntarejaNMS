{{-- Kamera di NVR: daftar channel hasil baca ISAPI dan setelannya. Hanya baca, tidak ada yang dikirim ke NVR. --}}
<section class="card" id="nvr"><div class="hd"><h2>Kamera di NVR</h2>
    @if($nvr)<span class="sub">{{ $nvr->channel_count }} kamera</span>@endif</div><div class="bd">
    @if($nvr)
        <dl class="facts">
            <dt>Status baca</dt><dd>
                @if(! $nvr->enabled)<span class="badge">nonaktif</span>
                @elseif($nvr->status === 'ok')<span class="badge ok">terbaca</span>
                @elseif($nvr->status === 'error')<span class="badge crit">gagal</span>
                @else<span class="badge">belum dibaca</span>@endif
                @if($nvr->last_at) <small class="muted">{{ $nvr->last_at->diffForHumans() }}</small>@endif</dd>
            <dt>Login</dt><dd>{{ $nvr->profile?->name ?? 'profil terhapus, pilih lagi' }}, {{ $nvr->https ? 'HTTPS' : 'HTTP' }} port {{ $nvr->http_port }}</dd>
        </dl>
        @if($nvr->status === 'error' && $nvr->last_error)<div class="alert error" style="margin-top:var(--space-sm)"><div>{{ $nvr->last_error }}</div></div>@endif
        @if($nvrChannels->isNotEmpty())
        <div class="table-wrap" style="margin-top:var(--space-sm)"><table class="t">
            <thead><tr><th>CH</th><th>Kamera</th><th>Di NVR</th></tr></thead>
            <tbody>
            @foreach($nvrChannels as $ch)
                <tr><td class="mono">{{ $ch->channel }}</td>
                    <td class="name">@if($ch->device)<a href="{{ route('devices.show', $ch->device) }}">{{ $ch->name }}</a>@else{{ $ch->name }}@endif
                        <small class="mono">{{ $ch->ip ?: 'tanpa IP' }}</small>
                        <small>{{ $ch->device ? 'terdaftar' : 'belum terdaftar' }}{{ $ch->camera_id ? ', ada di CCTV' : '' }}</small></td>
                    <td>@if($ch->online === null)<span class="badge">tidak diketahui</span>@elseif($ch->online)<span class="badge ok">tersambung</span>@else<span class="badge crit">terputus</span><small class="muted" style="display:block">{{ $ch->state_since?->diffForHumans() }}</small>@endif</td></tr>
            @endforeach
            </tbody></table></div>
        @endif
    @else
        <p class="muted" style="margin:0">ANTAREJA bisa membaca daftar kamera di NVR Hikvision ini, lalu menambahkan kameranya sebagai perangkat dan ke CCTV. Status tiap kamera menurut NVR ikut dipantau.</p>
    @endif

    @can('manage-devices')
    <details class="nvr-set" @if(! $nvr || $errors->has('profile_id') || $errors->has('http_port')) open @endif style="margin-top:var(--space-md)">
        <summary>{{ $nvr ? 'Setelan baca NVR' : 'Aktifkan baca kamera dari NVR' }}</summary>
        @if($camProfiles->isEmpty())
            <div class="alert info" style="margin-top:var(--space-sm)"><div>Buat dulu profil login berisi user dan password NVR di <a href="{{ route('cctv.manage') }}">CCTV, Kelola</a>. Profil yang sama dipakai untuk live view kamera lewat NVR.</div></div>
        @else
        <form method="post" action="{{ route('devices.nvr.save', $device) }}" class="form" style="margin-top:var(--space-sm)">@csrf @method('PUT')
            <div class="row">
                <div class="field"><label for="nvr_profile">Profil login NVR</label><select class="input @error('profile_id') is-err @enderror" id="nvr_profile" name="profile_id" required>
                    <option value="">Pilih profil</option>
                    @foreach($camProfiles as $p)<option value="{{ $p->id }}" @selected((int) old('profile_id', $nvr?->profile_id) === $p->id)>{{ $p->name }}</option>@endforeach</select>
                    <div class="hint">User dan password yang dipakai untuk login ke web NVR. Akun dengan hak lihat saja sudah cukup.</div><x-field-error name="profile_id"/></div>
                <div class="field"><label for="nvr_port">Port web NVR</label><input class="input mono @error('http_port') is-err @enderror" id="nvr_port" name="http_port" type="number" min="1" max="65535" value="{{ old('http_port', $nvr?->http_port ?? 80) }}" required>
                    <div class="hint">Bawaan 80, atau 443 bila HTTPS.</div><x-field-error name="http_port"/></div>
            </div>
            <label class="check"><input type="checkbox" name="https" value="1" @checked(old('https', $nvr?->https))><span>Pakai HTTPS</span></label>
            <label class="check"><input type="checkbox" name="auto_add" value="1" @checked(old('auto_add', $nvr?->auto_add ?? true))><span>Tambahkan kamera sebagai perangkat<small>Kamera yang IP-nya belum terdaftar dibuat sebagai perangkat CCTV baru (ping), di site yang sama dengan NVR. Yang sudah terdaftar cukup ditautkan.</small></span></label>
            <label class="check"><input type="checkbox" name="add_cctv" value="1" @checked(old('add_cctv', $nvr?->add_cctv ?? true))><span>Masukkan ke CCTV<small>Live view dan cek gambar lewat channel NVR, memakai profil login di atas. Kamera yang sudah ada di CCTV tidak dobel.</small></span></label>
            <label class="check"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $nvr?->enabled ?? true))><span>Baca otomatis tiap 5 menit</span></label>
            <div class="form-foot"><button class="btn primary"><x-icon name="refresh"/>Simpan dan baca sekarang</button></div>
        </form>
        @endif
        @if($nvr)
        <div class="row" style="margin-top:var(--space-sm);gap:var(--space-xs)">
            <form method="post" action="{{ route('devices.nvr.run', $device) }}">@csrf<button class="btn sm">Baca sekarang</button></form>
            <form method="post" action="{{ route('devices.nvr.destroy', $device) }}" data-confirm="Matikan baca kamera dari NVR {{ $device->name }}? Perangkat dan CCTV yang sudah ditambahkan tetap ada.">@csrf @method('DELETE')<button class="btn sm danger">Matikan</button></form>
        </div>
        @endif
    </details>
    @endcan
</div></section>
