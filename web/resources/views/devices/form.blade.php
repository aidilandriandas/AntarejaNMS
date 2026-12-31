@extends('layouts.app')
@php($editing = $device->exists)
@section('title', $editing ? 'Ubah ' . $device->name : 'Tambah perangkat')
@section('content')
<div class="crumbs"><a href="{{ route('devices.index') }}">Perangkat</a> / {{ $editing ? $device->name : 'Tambah' }}</div>
<div class="page-head"><div><h1>{{ $editing ? 'Ubah perangkat' : 'Tambah perangkat' }}</h1>
    <p>Uji koneksi dulu sebelum menyimpan. Pemantauan hanya membaca perangkat, tidak ada konfigurasi yang diubah.</p></div></div>

<form method="post" action="{{ $editing ? route('devices.update', $device) : route('devices.store') }}" class="grid g-main" data-device-form>
    @csrf @if($editing) @method('PUT') <input type="hidden" name="device_id" value="{{ $device->id }}"> @endif
    <section class="card"><div class="bd form">
        <div class="row">
            <div class="field"><label for="name">Nama perangkat</label>
                <input class="input @error('name') is-err @enderror" id="name" name="name" value="{{ old('name', $device->name) }}" placeholder="mis. Core Switch Pit A" required>
                <x-field-error name="name"/></div>
            <div class="field"><label for="host">Alamat IP / nama DNS</label>
                <input class="input mono @error('host') is-err @enderror" id="host" name="host" value="{{ old('host', $device->host) }}" placeholder="10.10.1.1" required autocapitalize="none" spellcheck="false">
                <x-field-error name="host"/></div>
        </div>
        <div class="row">
            <div class="field"><label for="site_id">Site</label>
                <select class="input" id="site_id" name="site_id">
                    <option value="">Tanpa site</option>
                    @foreach($sites as $s)<option value="{{ $s->id }}" @selected(old('site_id', $device->site_id) == $s->id)>{{ $s->code }} ({{ $s->name }})</option>@endforeach
                </select>
                <div class="hint">Belum ada? <a href="{{ route('sites.index') }}">Kelola site</a></div></div>
            <div class="field"><label for="category">Kategori</label>
                <select class="input" id="category" name="category">
                    @foreach(\App\Models\Device::CATEGORIES as $k => $v)<option value="{{ $k }}" @selected(old('category', $device->category) === $k)>{{ $v }}</option>@endforeach
                </select></div>
        </div>
        @can('manage-devices')
        @php($nvrSrc = $device->exists ? \App\Models\NvrSource::find($device->id) : null)
        <div class="nvr-box" data-show-if="category=nvr">
            <div class="section-title">Kamera di NVR</div>
            <div class="field"><label for="nvr_login">Login NVR</label>
                <select class="input @error('nvr_login') is-err @enderror" id="nvr_login" name="nvr_login">
                    <option value="">Jangan baca kamera dari NVR</option>
                    @foreach($camProfiles as $cp)<option value="{{ $cp->id }}" @selected((string) old('nvr_login', $nvrSrc?->profile_id) === (string) $cp->id)>Profil {{ $cp->name }}</option>@endforeach
                    <option value="new" @selected(old('nvr_login', ($camProfiles->isEmpty() && ! $nvrSrc) ? 'new' : null) === 'new')>Login baru</option>
                </select>
                <div class="hint">Untuk NVR Hikvision: semua kamera di NVR ini otomatis ditambahkan sebagai perangkat dan ke CCTV begitu disimpan, lalu dibaca ulang tiap 5 menit. Hanya membaca.</div><x-field-error name="nvr_login"/></div>
            <div class="row" data-show-if="nvr_login=new">
                <div class="field"><label for="nvr_user">User NVR</label><input class="input @error('nvr_user') is-err @enderror" id="nvr_user" name="nvr_user" value="{{ old('nvr_user') }}" maxlength="64" autocomplete="off"><x-field-error name="nvr_user"/></div>
                <div class="field"><label for="nvr_pass">Password NVR</label><input class="input @error('nvr_pass') is-err @enderror" id="nvr_pass" name="nvr_pass" type="password" maxlength="128" autocomplete="new-password">
                    <div class="hint">Disimpan terenkripsi sebagai profil login, dipakai juga untuk live view.</div><x-field-error name="nvr_pass"/></div>
            </div>
            <div class="row">
                <div class="field"><label for="nvr_port">Port web NVR</label><input class="input mono @error('nvr_port') is-err @enderror" id="nvr_port" name="nvr_port" type="number" min="1" max="65535" value="{{ old('nvr_port', $nvrSrc?->http_port ?? 80) }}"><x-field-error name="nvr_port"/></div>
                <label class="check"><input type="checkbox" name="nvr_https" value="1" @checked(old('nvr_https', $nvrSrc?->https))><span>Pakai HTTPS</span></label>
            </div>
        </div>
        @endcan
        <div class="field"><label for="parent_id">Perangkat induk (uplink) <span class="muted">(opsional)</span></label>
            <select class="input @error('parent_id') is-err @enderror" id="parent_id" name="parent_id">
                <option value="">Tanpa induk</option>
                @foreach($parents as $pd)<option value="{{ $pd->id }}" @selected(old('parent_id', $device->parent_id) == $pd->id)>{{ $pd->name }} ({{ $pd->host }})</option>@endforeach
            </select>
            <div class="hint">Perangkat yang dilewati untuk menjangkau perangkat ini (mis. radio PTP atau switch distribusi). Bila induk down, problem perangkat ini ditandai <em>terdampak</em> dan tidak membanjiri notifikasi.</div>
            <x-field-error name="parent_id"/></div>
        @if($templates->isNotEmpty())
        <div class="field"><label for="template_id">Templat</label>
            <select class="input @error('template_id') is-err @enderror" id="template_id" name="template_id"><option value="">Tanpa templat</option>
                @foreach($templates as $tp)<option value="{{ $tp->id }}" @selected(old('template_id', $device->template_id) == $tp->id)>{{ $tp->name }}</option>@endforeach</select>
            <div class="hint">Ambang, cek layanan, exporter, dan trigger dari <a href="{{ route('templates.index') }}">templat</a>. Ambang yang diisi di bawah menang atas ambang templat.</div><x-field-error name="template_id"/></div>
        <div class="field"><label for="macros">Makro perangkat <span class="muted">(opsional)</span></label><textarea class="input mono @error('macros') is-err @enderror" id="macros" name="macros" rows="2" placeholder="PORT_WEB=8443">{{ old('macros', \App\Services\TemplateSync::macroText($device->macros)) }}</textarea>
            <div class="hint">NAMA=nilai per baris, menimpa makro templat.</div><x-field-error name="macros"/></div>
        @endif
        @if($collectors->isNotEmpty())
        <div class="field"><label for="collector_id">Dipantau dari</label>
            <select class="input @error('collector_id') is-err @enderror" id="collector_id" name="collector_id">
                <option value="">Server pusat</option>
                @foreach($collectors as $col)<option value="{{ $col->id }}" @selected(old('collector_id', $device->collector_id) == $col->id)>Collector site {{ $col->name }}{{ $col->site ? ' (' . $col->site->code . ')' : '' }}</option>@endforeach
            </select>
            <div class="hint">Pilih collector site bila perangkat ada di site dengan jalur ke pusat yang bisa putus. Status tetap tercatat saat jalur putus dan dikirim begitu pulih.</div>
            <x-field-error name="collector_id"/></div>
        @endif
        <div class="field"><label for="notes">Catatan <span class="muted">(opsional)</span></label>
            <textarea class="input" id="notes" name="notes" rows="2" placeholder="Lokasi rak, PIC, nomor sirkuit">{{ old('notes', $device->notes) }}</textarea></div>
        <div class="field"><label for="coord">Titik koordinat <span class="muted">(opsional)</span></label>
            <input class="input mono @error('coord') is-err @enderror" id="coord" name="coord" maxlength="64" inputmode="decimal" placeholder="-2.123456, 115.123456"
                value="{{ old('coord', $device->lat !== null && $device->lng !== null ? rtrim(rtrim(number_format($device->lat, 6, '.', ''), '0'), '.') . ', ' . rtrim(rtrim(number_format($device->lng, 6, '.', ''), '0'), '.') : '') }}">
            <div class="hint">Lintang, bujur. Di Google Maps klik kanan titik lokasinya, klik angka koordinat paling atas untuk menyalin, lalu tempel di sini. Kosongkan untuk menghapus titik dari Peta lokasi. Bisa juga digeser langsung di <a href="{{ route('map.index') }}">Peta lokasi</a>.
                Bila isian Location SNMP di perangkat memuat koordinat, titik terisi sendiri.@if($device->sys_location) Location SNMP perangkat ini: <span class="mono">{{ $device->sys_location }}</span>.@endif</div>
            <x-field-error name="coord"/></div>

        <div class="section-title">Pemantauan</div>
        <label class="check"><input type="checkbox" name="ping_enabled" value="1" @checked(old('ping_enabled', $device->ping_enabled))>
            <span>Ping tiap menit<small>Matikan hanya bila perangkat memblokir ICMP, status lalu dinilai dari SNMP.</small></span></label>
        <x-field-error name="ping_enabled"/>
        <label class="check"><input type="checkbox" name="snmp_enabled" value="1" data-toggle="snmp" @checked(old('snmp_enabled', $device->snmp_enabled))>
            <span>Baca SNMP tiap 5 menit<small>Uptime, reboot, port & trafik.</small></span></label>

        <div data-section="snmp" class="form">
            <div class="row r3">
                <div class="field"><label for="snmp_version">Versi</label>
                    <select class="input" id="snmp_version" name="snmp_version" data-toggle="v3">
                        @foreach(['2c' => 'v2c', '3' => 'v3', '1' => 'v1'] as $k => $v)<option value="{{ $k }}" @selected((string) old('snmp_version', $device->snmp_version) === (string) $k)>{{ $v }}</option>@endforeach
                    </select></div>
                <div class="field"><label for="snmp_port">Port UDP</label>
                    <input class="input" id="snmp_port" name="snmp_port" type="number" min="1" max="65535" value="{{ old('snmp_port', $device->snmp_port) }}"></div>
                <div class="field" data-section="v2"><label for="snmp_community">Community</label>
                    <input class="input @error('snmp_community') is-err @enderror" id="snmp_community" name="snmp_community" type="password" autocomplete="off"
                        placeholder="{{ $device->hasSecret('snmp_community_enc') ? '•••••• (tersimpan, kosongkan bila tetap)' : '' }}">
                    <x-field-error name="snmp_community"/></div>
            </div>
            <div data-section="v3" class="form">
                <div class="row">
                    <div class="field"><label for="snmp_v3_user">User</label>
                        <input class="input @error('snmp_v3_user') is-err @enderror" id="snmp_v3_user" name="snmp_v3_user" value="{{ old('snmp_v3_user', $device->snmp_v3_user) }}" autocomplete="off"><x-field-error name="snmp_v3_user"/></div>
                    <div class="field"><label for="snmp_v3_level">Tingkat keamanan</label>
                        <select class="input" id="snmp_v3_level" name="snmp_v3_level">
                            @foreach(['authPriv' => 'authPriv (auth + enkripsi), disarankan', 'authNoPriv' => 'authNoPriv (auth saja)', 'noAuthNoPriv' => 'noAuthNoPriv'] as $k => $v)
                                <option value="{{ $k }}" @selected(old('snmp_v3_level', $device->snmp_v3_level ?? 'authPriv') === $k)>{{ $v }}</option>@endforeach
                        </select></div>
                </div>
                <div class="row">
                    <div class="field"><label for="snmp_v3_auth_proto">Protokol auth</label>
                        <select class="input" id="snmp_v3_auth_proto" name="snmp_v3_auth_proto">
                            @foreach(['SHA', 'SHA256', 'SHA512', 'SHA224', 'SHA384', 'MD5'] as $p)<option @selected(old('snmp_v3_auth_proto', $device->snmp_v3_auth_proto ?? 'SHA') === $p)>{{ $p }}</option>@endforeach
                        </select></div>
                    <div class="field"><label for="snmp_v3_auth_pass">Password auth</label>
                        <input class="input @error('snmp_v3_auth_pass') is-err @enderror" id="snmp_v3_auth_pass" name="snmp_v3_auth_pass" type="password" autocomplete="new-password"
                            placeholder="{{ $device->hasSecret('snmp_v3_auth_enc') ? '•••••• (tersimpan)' : '' }}"><x-field-error name="snmp_v3_auth_pass"/></div>
                </div>
                <div class="row">
                    <div class="field"><label for="snmp_v3_priv_proto">Protokol privacy</label>
                        <select class="input" id="snmp_v3_priv_proto" name="snmp_v3_priv_proto">
                            @foreach(['AES', 'AES256', 'AES192', 'DES'] as $p)<option @selected(old('snmp_v3_priv_proto', $device->snmp_v3_priv_proto ?? 'AES') === $p)>{{ $p }}</option>@endforeach
                        </select></div>
                    <div class="field"><label for="snmp_v3_priv_pass">Password privacy</label>
                        <input class="input @error('snmp_v3_priv_pass') is-err @enderror" id="snmp_v3_priv_pass" name="snmp_v3_priv_pass" type="password" autocomplete="new-password"
                            placeholder="{{ $device->hasSecret('snmp_v3_priv_enc') ? '•••••• (tersimpan)' : '' }}"><x-field-error name="snmp_v3_priv_pass"/></div>
                </div>
            </div>
            <p class="hint muted" style="margin:0">Kredensial disimpan terenkripsi dan tidak pernah ditampilkan kembali.</p>
        </div>

        <details class="thr" id="ssh" @if($errors->has('ssh_*') || $errors->has('cfg_type') || $device->cfg_type || request('buka') === 'ipmap') open @endif>
            <summary class="section-title" style="cursor:pointer;list-style:none">Backup konfigurasi (SSH, hanya baca) {{ $device->cfg_type ? '(aktif)' : '' }}</summary>
            <p class="hint muted" style="margin:10px 0">Konfigurasi diambil harian dan saat diminta; perubahan dicatat sebagai versi dengan diff. Hanya perintah tampil/ekspor yang dijalankan, tidak ada yang mengubah perangkat. Disarankan user khusus dengan hak <em>read</em>.</p>
            <div class="row r3">
                <div class="field"><label for="cfg_type">Jenis</label><select class="input @error('cfg_type') is-err @enderror" id="cfg_type" name="cfg_type">
                    <option value="">Tidak di-backup</option>
                    @foreach(\App\Models\Device::CFG_TYPES as $k => $v)<option value="{{ $k }}" @selected(old('cfg_type', $device->cfg_type) === $k)>{{ $v }}</option>@endforeach</select></div>
                <div class="field"><label for="ssh_user">User SSH</label><input class="input @error('ssh_user') is-err @enderror" id="ssh_user" name="ssh_user" value="{{ old('ssh_user', $device->ssh_user) }}" autocomplete="off"><x-field-error name="ssh_user"/></div>
                <div class="field"><label for="ssh_port">Port</label><input class="input" type="number" id="ssh_port" name="ssh_port" value="{{ old('ssh_port', $device->ssh_port ?? 22) }}"></div>
            </div>
            <div class="field"><label for="ssh_password">Password SSH</label><input class="input @error('ssh_password') is-err @enderror" type="password" id="ssh_password" name="ssh_password" autocomplete="new-password"
                placeholder="{{ $device->hasSecret('ssh_password_enc') ? '•••••• (tersimpan, kosongkan bila tetap)' : '' }}"><x-field-error name="ssh_password"/></div>
        </details>

        <details class="thr" id="ipmap" @if($errors->has('ipmap_*') || $device->ipmap_kind || request('buka') === 'ipmap') open @endif>
            <summary class="section-title" style="cursor:pointer;list-style:none">Mapping IP otomatis (DHCP dan ARP, hanya baca) {{ $device->ipmap_kind ? '(aktif)' : '' }}</summary>
            <p class="hint muted" style="margin:10px 0">Untuk router atau firewall yang membagi IP. Daftar lease DHCP dan tabel ARP beserta nama host dan komentarnya dibaca tiap 15 menit, lalu mengisi Daftar IP di IPAM secara otomatis. Catatan IP yang diisi manual atau dari Excel tidak ditimpa. Tidak ada perintah yang mengubah perangkat.</p>
            <div class="row r3">
                <div class="field"><label for="ipmap_kind">Baca dari</label><select class="input @error('ipmap_kind') is-err @enderror" id="ipmap_kind" name="ipmap_kind">
                    <option value="">Tidak dibaca</option>
                    @foreach(\App\Models\Device::IPMAP_KINDS as $k => $v)<option value="{{ $k }}" @selected(old('ipmap_kind', $device->ipmap_kind) === $k)>{{ $v }}</option>@endforeach</select><x-field-error name="ipmap_kind"/></div>
                <div class="field"><label for="ipmap_token">Token REST API FortiGate</label><input class="input @error('ipmap_token') is-err @enderror" type="password" id="ipmap_token" name="ipmap_token" autocomplete="new-password"
                    placeholder="{{ $device->hasSecret('ipmap_token_enc') ? '•••••• (tersimpan, kosongkan bila tetap)' : 'hanya untuk FortiGate' }}"><x-field-error name="ipmap_token"/></div>
                <div class="field"><label for="ipmap_port">Port HTTPS FortiGate</label><input class="input" type="number" id="ipmap_port" name="ipmap_port" value="{{ old('ipmap_port', $device->ipmap_port ?? 443) }}"></div>
            </div>
            <ul class="hint muted" style="margin:6px 0 0;padding-left:18px">
                <li><b>MikroTik</b>: memakai User dan Password SSH di bagian Backup konfigurasi di atas (Jenis backup boleh dibiarkan Tidak di-backup). Cukup user grup <em>read</em>. Perintah yang dijalankan: <code>/ip dhcp-server lease print</code>, <code>/ip arp print</code>, <code>/ip address print</code>, <code>/interface vlan print</code>, dan <code>/queue simple print</code>.</li>
                <li><b>FortiGate</b>: buat REST API Admin di System, Administrators, dengan profil admin yang hanya punya izin baca, dan isi Trusted Hosts dengan IP server ANTAREJA. Sertifikat HTTPS dicatat saat pertama terhubung dan harus tetap sama setelahnya.</li>
            </ul>
            @if($device->ipmap_at)<p class="hint" style="margin:8px 0 0">Terakhir dibaca {{ $device->ipmap_at->diffForHumans() }}: @if($device->ipmap_ok)<span class="txt-ok">{{ $device->ipmap_count }} alamat</span>@else<span class="txt-crit">{{ $device->ipmap_error }}</span>@endif</p>@endif
        </details>

        <details class="thr" @if($errors->has('thr.*') || ! empty($device->thresholds)) open @endif>
            <summary class="section-title" style="cursor:pointer;list-style:none">Ambang khusus perangkat ini {{ ! empty($device->thresholds) ? '(' . count($device->thresholds) . ' diatur)' : '' }}</summary>
            <p class="hint muted" style="margin:10px 0">Kosongkan untuk memakai ambang bawaan. Contoh: radio PTP jarak jauh boleh latensi & sinyal lebih longgar daripada core switch.</p>
            @include('partials.thresholds', ['values' => $device->thresholds ?? [], 'inherited' => $device->template?->thresholds ?? []])
        </details>

        @if($editing)
            <label class="check" style="border-top:1px solid var(--line);padding-top:14px"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $device->enabled))>
                <span>Perangkat aktif dipantau<small>Matikan sementara (mis. perangkat dipindah/diperbaiki) tanpa menghapus riwayat.</small></span></label>
        @else
            <input type="hidden" name="enabled" value="1">
        @endif
        <div class="form-foot">
            <a class="btn" href="{{ $editing ? route('devices.show', $device) : route('devices.index') }}">Batal</a>
            <button class="btn primary">{{ $editing ? 'Simpan perubahan' : 'Simpan & mulai pantau' }}</button>
        </div>
    </div></section>

    <aside class="stack">
        <section class="card"><div class="hd"><h2>Uji koneksi</h2></div><div class="bd">
            <div class="testbox">
                <p style="margin:0 0 10px" class="muted">Ping dan SNMP dari server ANTAREJA ke perangkat, memakai isian di form. Tidak ada yang disimpan.</p>
                <button type="button" class="btn" data-test-url="{{ route('devices.test') }}"><x-icon name="pulse"/>Uji sekarang</button>
                <div class="res" data-test-result aria-live="polite"></div>
            </div>
        </div></section>
        @if($editing)
            <section class="card"><div class="hd"><h2>Hapus perangkat</h2></div><div class="bd">
                <p class="muted" style="margin-top:0">Riwayat kejadian ikut terhapus. Untuk berhenti sementara, cukup hilangkan centang <em>Perangkat aktif</em>.</p>
                <button type="submit" form="del-form" class="btn danger"><x-icon name="trash"/>Hapus {{ $device->name }}</button>
            </div></section>
        @endif
    </aside>
</form>
@if($editing)
    <form id="del-form" method="post" action="{{ route('devices.destroy', $device) }}" data-confirm="Hapus {{ $device->name }} beserta riwayatnya? Kamera CCTV yang terhubung ke perangkat ini ikut dihapus.">@csrf @method('DELETE')</form>
@endif
@endsection
