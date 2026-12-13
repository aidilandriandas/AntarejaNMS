// Command Center tambang: layar video wall. Data dari /command-center/data tiap 15 detik,
// CCTV bergantian per halaman (6 kamera, ganti tiap 12 detik, gambar diperbarui tiap 6 detik),
// peta lokasi memakai modul peta yang sama dengan menu Peta lokasi.

const $ = (s, el = document) => el.querySelector(s);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const root = $('[data-cc]');
const PER_PAGE = 6;
const ROTATE_MS = 12000;
const SNAP_MS = 6000;

const hm = (iso) => new Date(iso).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false });
const dayHm = (iso) => {
    const d = new Date(iso);
    const today = new Date();
    const tmr = new Date(); tmr.setDate(today.getDate() + 1);
    const day = d.toDateString() === today.toDateString() ? 'hari ini' : d.toDateString() === tmr.toDateString() ? 'besok' : d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });
    return `${day} ${hm(iso)}`;
};
const ago = (iso) => {
    const s = Math.max(0, (Date.now() - new Date(iso)) / 1000);
    if (s < 60) return 'baru saja';
    if (s < 3600) return `${Math.floor(s / 60)} mnt`;
    if (s < 86400) return `${Math.floor(s / 3600)} jam ${Math.floor((s % 3600) / 60)} mnt`;
    return `${Math.floor(s / 86400)} hari`;
};
const clockOf = (ms) => {
    const s = Math.max(0, Math.round(ms / 1000));
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    const ss = s % 60;
    return (h ? `${h}:` : '') + `${String(m).padStart(h ? 2 : 1, '0')}:${String(ss).padStart(2, '0')}`;
};

// ---------- Jam ----------
const tick = () => {
    const now = new Date();
    $('[data-clock]').textContent = now.toLocaleTimeString('id-ID', { hour12: false });
    $('[data-date]').textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    countdowns();
};
setInterval(tick, 1000);

// ---------- Hitung mundur info (blasting dsb.) ----------
let notices = [];
function countdowns() {
    document.querySelectorAll('[data-count-to]').forEach((el) => {
        const ms = new Date(el.dataset.countTo) - Date.now();
        el.textContent = ms > 0 ? clockOf(ms) : '0:00';
    });
    // Spanduk blasting di kepala layar: sedang berlangsung, atau mulai dalam 60 menit
    const now = Date.now();
    const blasts = notices.filter((n) => n.kind === 'blasting' && (!n.ends || new Date(n.ends) > now));
    const active = blasts.find((n) => new Date(n.starts) <= now);
    const soon = blasts.filter((n) => new Date(n.starts) > now && new Date(n.starts) - now <= 3600e3).sort((a, b) => new Date(a.starts) - new Date(b.starts))[0];
    const box = $('[data-blast]');
    const show = active || soon;
    box.hidden = !show;
    if (!show) return;
    box.className = `cc-blast ${active ? 'on' : 'soon'}`;
    const where = show.site ? ` ${esc(show.site)}` : '';
    box.innerHTML = active
        ? `<b>BLASTING BERLANGSUNG${where}</b><span>${esc(show.title)}${show.ends ? `, aman dalam <i>${clockOf(new Date(show.ends) - now)}</i>` : ''}</span>`
        : `<b>BLASTING${where} DALAM <i>${clockOf(new Date(show.starts) - now)}</i></b><span>${esc(show.title)}, ${hm(show.starts)}</span>`;
}

// ---------- Render ----------
const KPI = (k, val, sub, tone) => {
    const el = $(`[data-k="${k}"]`);
    $('.val', el).textContent = val;
    $('.sub', el).textContent = sub;
    el.className = `cc-kpi ${tone || ''}`;
};

function render(d) {
    const a = d.alarm;
    const alarm = $('[data-alarm]');
    alarm.className = `cc-alarm ${a.level}`;
    $('span', alarm).textContent = a.text;

    const k = d.kpi;
    KPI('avail', k.availability === null ? '?' : `${k.availability.toFixed(k.availability === 100 ? 0 : 2)}%`, `${k.down} down dari ${k.up + k.down} perangkat`,
        k.availability === null ? '' : k.availability >= 99.5 ? 'ok' : k.availability >= 97 ? 'warn' : 'crit');
    $('[data-k="avail"] .bar i').style.width = `${k.availability ?? 0}%`;
    KPI('dev', `${k.up}/${k.devices}`, k.down ? `${k.down} down` : 'tidak ada yang down', k.down ? 'crit' : 'ok');
    KPI('cam', k.cams ? `${k.cams_ok}/${k.cams}` : '0', k.cams ? (k.cams - k.cams_ok ? `${k.cams - k.cams_ok} bermasalah` : 'semua tampil') : 'belum ada kamera',
        !k.cams ? '' : k.cams - k.cams_ok ? 'warn' : 'ok');
    KPI('radio', k.radio ? `${k.radio - k.radio_lost}/${k.radio}` : '0', k.radio ? [k.radio_lost ? `${k.radio_lost} putus` : null, k.radio_weak ? `${k.radio_weak} sinyal lemah` : null].filter(Boolean).join(', ') || 'semua tersambung' : 'belum ada link',
        !k.radio ? '' : k.radio_lost ? 'crit' : k.radio_weak ? 'warn' : 'ok');
    KPI('prob', k.problems, k.crit ? `${k.crit} High/Disaster ${d.ack ? 'belum ACK' : 'aktif'}` : k.problems ? 'tidak ada yang kritis' : 'bersih', k.crit ? 'crit' : k.problems ? 'warn' : 'ok');
    KPI('inc', k.incidents, k.incidents ? 'sedang ditangani' : 'tidak ada', k.incidents ? 'warn' : 'ok');
    KPI('job', k.jobs, k.jobs_overdue ? `${k.jobs_overdue} lewat tenggat` : 'tidak ada yang telat', k.jobs_overdue ? 'warn' : '');

    $('[data-oncall]').innerHTML = d.oncall.length ? `<small>Piket</small> ${d.oncall.map((o) => `<b>${esc(o.name)}</b> s.d. ${esc(o.until)}`).join(', ')}` : '';

    // Area
    $('[data-area-n]').textContent = d.areas.length ? `${d.areas.filter((x) => x.state !== 'ok').length} perlu perhatian dari ${d.areas.length}` : '';
    $('[data-areas]').innerHTML = d.areas.length ? d.areas.map((x) => {
        const bits = [
            x.down ? `<span class="crit">${x.down} down</span>` : null,
            x.problems ? `<span class="warn">${x.problems} problem</span>` : null,
            x.cams_bad ? `<span class="warn">${x.cams_bad} CCTV</span>` : null,
            x.radio_lost ? `<span class="crit">${x.radio_lost} radio putus</span>` : null,
        ].filter(Boolean);
        return `<li class="${x.state}"><a href="${esc(x.url)}"><i class="dot"></i><span class="nm"><b>${esc(x.code)}</b><small>${esc(x.name)}</small></span>
            <span class="st">${bits.length ? bits.join('') : '<span class="ok">Normal</span>'}<small>${x.devices} perangkat${x.cams ? `, ${x.cams} CCTV` : ''}</small></span></a></li>`;
    }).join('') : '<li class="empty">Belum ada site dengan perangkat</li>';

    // Info operasional
    notices = d.notices;
    $('[data-info-n]').textContent = d.notices.length || '';
    $('[data-notices]').innerHTML = d.notices.length ? d.notices.map((n) => {
        const active = n.phase === 'active';
        const when = active
            ? (n.ends ? `Berlaku s.d. ${dayHm(n.ends)}, sisa <i data-count-to="${esc(n.ends)}"></i>` : `Berlaku sejak ${dayHm(n.starts)}`)
            : `Mulai ${dayHm(n.starts)}, dalam <i data-count-to="${esc(n.starts)}"></i>`;
        return `<article class="cc-note ${esc(n.level)} k-${esc(n.kind)} ${active ? 'active' : 'soon'}">
            <div class="kd">${esc(n.kind_label)}${n.site ? ` <span>${esc(n.site)}</span>` : ''}<em>${active ? 'Berlaku' : 'Segera'}</em></div>
            <b>${esc(n.title)}</b>${n.detail ? `<p>${esc(n.detail)}</p>` : ''}<div class="wh">${when}</div></article>`;
    }).join('') : '<div class="empty">Tidak ada info operasional. Operator bisa menambahkan jadwal blasting, cuaca, kondisi jalan, atau info K3.</div>';

    // Problem
    $('[data-prob-n]').textContent = d.kpi.problems || '';
    $('[data-problems]').innerHTML = d.problems.length ? d.problems.map((p) => `<li class="${esc(p.tone)}"><span class="sv">${esc(p.sev)}</span>
        <span class="tx"><b>${esc(p.title)}</b><small>${esc([p.device, p.site].filter(Boolean).join(', '))}</small></span>
        <span class="ag">${ago(p.since)}${p.acked ? '<small>ACK</small>' : ''}</span></li>`).join('') : '<li class="empty">Tidak ada problem aktif</li>';

    setCams(d.cams);
    countdowns();
}

// ---------- CCTV bergantian ----------
// Gambar halaman berikutnya dimuat lebih dulu di belakang layar; halaman baru baru ditampilkan setelah gambarnya siap
// (paling lama PRELOAD_MS), jadi tidak ada kotak kosong saat berganti. Gambar terakhir tiap kamera disimpan di
// `shot` supaya langsung tampil bila kamera itu muncul lagi.
const PRELOAD_MS = 6000;
let cams = [];
let page = 0;
let busy = false;
const shot = new Map(); // snap -> { src, ok }
const camsEl = $('[data-cams]');
const frameUrl = (snap) => `/live/frame.jpeg?src=${encodeURIComponent(snap)}&t=${Date.now()}`;
const pages = () => Math.max(1, Math.ceil(cams.length / PER_PAGE));
const sliceOf = (pg) => cams.slice(pg * PER_PAGE, pg * PER_PAGE + PER_PAGE);

// Muat satu gambar kamera; selesai saat berhasil, gagal, atau habis waktu.
function load(snap, timeout = PRELOAD_MS) {
    return new Promise((done) => {
        const img = new Image();
        const t = setTimeout(() => { img.onload = img.onerror = null; done(); }, timeout);
        img.onload = () => {
            clearTimeout(t);
            const go = () => { shot.set(snap, { src: img.src, ok: true }); done(); };
            img.decode ? img.decode().then(go, go) : go();
        };
        img.onerror = () => { clearTimeout(t); if (!shot.get(snap)?.ok) shot.set(snap, { src: null, ok: false }); done(); };
        img.src = frameUrl(snap);
    });
}
const preload = (pg) => Promise.all(sliceOf(pg).map((c) => load(c.snap)));

function setCams(list) {
    const changed = JSON.stringify(list.map((c) => c.snap + (c.bad || ''))) !== JSON.stringify(cams.map((c) => c.snap + (c.bad || '')));
    cams = list;
    if (!changed) return;
    if (page >= pages()) page = 0;
    drawCams();
    if (!camsEl.dataset.started) { camsEl.dataset.started = '1'; preload(page).then(paint); }
}
function drawCams() {
    $('[data-cam-page]').textContent = cams.length > PER_PAGE ? `${page + 1}/${pages()}, ${cams.length} kamera` : cams.length ? `${cams.length} kamera` : '';
    const slice = sliceOf(page);
    camsEl.innerHTML = slice.length ? slice.map((c) => {
        const s = shot.get(c.snap);
        const state = s?.ok ? '' : s ? 'nosignal' : 'loading';
        return `<figure class="cc-cam ${c.bad ? 'bad' : ''} ${state}" data-snap="${esc(c.snap)}">${s?.ok ? `<img alt="" src="${esc(s.src)}">` : '<img alt="" hidden>'}
        <span class="nosig">Tidak ada gambar</span><span class="wait">Memuat gambar</span>${c.bad ? `<span class="flag">${esc(c.bad)}</span>` : ''}
        <figcaption><b>${esc(c.name)}</b>${c.site ? `<small>${esc(c.site)}</small>` : ''}</figcaption></figure>`;
    }).join('') : '<div class="empty">Belum ada kamera. Tambahkan di menu CCTV.</div>';
}
// Pasang gambar yang sudah tersimpan ke kotak yang tampil, tanpa membangun ulang kotaknya.
function paint() {
    camsEl.querySelectorAll('.cc-cam[data-snap]').forEach((fig) => {
        const s = shot.get(fig.dataset.snap);
        if (!s) return;
        const img = $('img', fig);
        fig.classList.remove('loading');
        fig.classList.toggle('nosignal', !s.ok);
        if (s.ok && img.getAttribute('src') !== s.src) { img.src = s.src; img.hidden = false; }
    });
}
// Perbarui gambar halaman yang tampil
async function snaps() {
    if (document.hidden || busy) return;
    await preload(page);
    paint();
}
setInterval(snaps, SNAP_MS);
// Ganti halaman: muat dulu, baru tampilkan
setInterval(async () => {
    if (cams.length <= PER_PAGE || busy || document.hidden) return;
    busy = true;
    const next = (page + 1) % pages();
    await preload(next);
    page = next;
    drawCams();
    busy = false;
}, ROTATE_MS);

// ---------- Peta ----------
const geoEl = $('[data-geo]');
if (geoEl) {
    import('./map.js').then(async ({ createMap }) => {
        const geo = createMap(geoEl, { csrf: () => '' });
        await geo.load();
        setInterval(() => { if (!document.hidden) geo.load(); }, 30000);
        window.addEventListener('resize', () => geo.map.invalidateSize());
    }).catch(() => {});
}

// ---------- Ambil data ----------
let lastOk = 0;
async function refresh() {
    try {
        const r = await fetch(root.dataset.url, { headers: { Accept: 'application/json' } });
        if (r.status === 401 || r.status === 419 || r.redirected) { $('[data-overlay]').hidden = false; return; }
        if (!r.ok) return;
        render(await r.json());
        lastOk = Date.now();
        $('[data-overlay]').hidden = true;
    } catch { /* jaringan putus sebentar: coba lagi di putaran berikut */ }
    $('[data-live]').classList.toggle('stale', Date.now() - lastOk > 60000);
}
tick();
refresh();
setInterval(() => { if (!document.hidden) refresh(); }, 15000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
// Muat ulang halaman tiap 6 jam supaya kamera baru dan versi baru ikut terpakai di layar yang menyala terus
setTimeout(() => location.reload(), 6 * 3600e3);

const fs = () => (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen().catch(() => {}));
$('[data-fs]').addEventListener('click', fs);
document.addEventListener('keydown', (e) => { if ((e.key === 'f' || e.key === 'F') && e.target === document.body) fs(); });
