// ANTAREJA NMS — perilaku halaman (tanpa framework).
import '@fontsource/plus-jakarta-sans/400.css';
import '@fontsource/plus-jakarta-sans/500.css';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import '@fontsource/plus-jakarta-sans/800.css';
import '@fontsource/ibm-plex-mono/400.css';
import uPlot from 'uplot';
import * as chartkit from './chartkit.js';

// Sidebar: ingat posisi gulir antarhalaman supaya tidak kembali ke atas setelah klik menu.
// Bila belum ada posisi tersimpan (atau menu aktif tidak terlihat), gulir menu aktif ke dalam pandangan.
(() => {
    const nav = document.querySelector('.side .nav');
    if (!nav) return;
    const KEY = 'antareja.navScroll';
    let saved = null;
    try { saved = sessionStorage.getItem(KEY); } catch { /* penyimpanan diblokir */ }
    if (saved !== null) nav.scrollTop = Number(saved) || 0;
    const on = nav.querySelector('a.on');
    if (on) {
        const n = nav.getBoundingClientRect(), a = on.getBoundingClientRect();
        if (a.top < n.top || a.bottom > n.bottom) on.scrollIntoView({ block: 'center' });
    }
    const save = () => { try { sessionStorage.setItem(KEY, String(nav.scrollTop)); } catch { /* abaikan */ } };
    nav.addEventListener('click', (e) => { if (e.target.closest('a')) save(); });
    window.addEventListener('pagehide', save);
})();

const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const csrf = () => $('meta[name="csrf-token"]')?.content;

// Tema terang/gelap (disimpan per browser)
$$('[data-theme-toggle]').forEach((b) => b.addEventListener('click', () => {
    const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    try { localStorage.setItem('ant-theme', next); } catch (e) { /* mode privat */ }
    window.dispatchEvent(new Event('ant-theme'));
}));

// Menu di layar kecil
$$('[data-menu]').forEach((b) => b.addEventListener('click', () => document.body.classList.toggle('nav-open')));

// Kirim form saat pilihan berubah (filter) & tombol cetak — pengganti atribut onchange/onclick (CSP tanpa skrip inline)
$$('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form?.submit()));
$$('[data-print]').forEach((el) => el.addEventListener('click', () => window.print()));

// Tampilkan field sesuai pilihan lain: data-show-if="nama=nilai1,nilai2". Tanpa JS semua field tampil.
$$('[data-show-if]').forEach((el) => {
    const [name, vals] = el.dataset.showIf.split('=');
    const src = el.closest('form')?.querySelector(`[name="${name}"]`);
    if (!src) return;
    const ok = vals.split(',');
    const sync = () => { el.hidden = !ok.includes(src.value); };
    src.addEventListener('change', sync);
    sync();
});
// Satuan ambang mengikuti metrik terpilih
$$('[data-unit-src]').forEach((sel) => {
    const out = sel.closest('form')?.querySelector('[data-unit-out]');
    if (!out) return;
    const sync = () => { out.textContent = sel.selectedOptions[0]?.dataset.unit || ''; };
    sel.addEventListener('change', sync);
    sync();
});

// Saring opsi <select multiple> dengan kotak cari; opsi yang sudah dipilih tetap tampil
$$('[data-filter-select]').forEach((inp) => {
    const sel = document.getElementById(inp.dataset.filterSelect);
    if (!sel) return;
    inp.addEventListener('input', () => {
        const q = inp.value.trim().toLowerCase();
        for (const o of sel.options) o.hidden = q !== '' && !o.selected && !o.text.toLowerCase().includes(q);
    });
});

// Muat ulang halaman berkala (mis. Ringkasan), ditunda selama panel pengaturan terbuka atau tab tersembunyi
const autoReload = $('[data-autoreload]');
if (autoReload) {
    // jangan muat ulang saat sedang mengisi form atau modal terbuka, supaya isian tidak hilang
    let typed = false;
    document.addEventListener('input', () => { typed = true; });
    setTimeout(function again() {
        const el = document.activeElement;
        const busy = typed || (el && el.matches('input, textarea, select')) || $('dialog[open], .modal.open, [data-modal]:not([hidden])');
        if ($('[data-dash-panel]:not([hidden])') || busy) { setTimeout(again, 15000); return; }
        if (!document.hidden) location.reload();
        else document.addEventListener('visibilitychange', () => location.reload(), { once: true });
    }, (+autoReload.dataset.autoreload || 60) * 1000);
}

// CCTV kelola: pilih perangkat NVR/kamera mengisi host, site, dan nama
$('[data-cam-device]')?.addEventListener('change', (e) => {
    const o = e.target.selectedOptions[0];
    const host = document.getElementById('host');
    if (o?.dataset.host && !host.value) host.value = o.dataset.host;
    const site = $('[data-cam-site]');
    if (site) site.value = o?.dataset.site || '';
    const name = document.getElementById('name');
    if (o?.value && !name.value) name.value = o.textContent.replace(/\s*\(.*\)$/, '');
});

// Konfirmasi sebelum aksi berbahaya
$$('form[data-confirm]').forEach((f) => f.addEventListener('submit', (e) => {
    if (!confirm(f.dataset.confirm)) e.preventDefault();
}));

// Popup form (komponen x-modal)
const focusModal = (m) => $('input:not([type=hidden]):not([readonly]), select, textarea', m)?.focus();
$$('[data-modal]').forEach((m) => {
    const close = $('[data-modal-close]', m);
    const hide = (e) => {
        if (close?.getAttribute('href') !== '#') return; // dibuka server: tautan membersihkan alamat
        e.preventDefault();
        m.hidden = true;
    };
    close?.addEventListener('click', hide);
    $$('[data-modal-cancel]', m).forEach((c) => c.addEventListener('click', hide));
    m.addEventListener('click', (e) => { if (e.target === m) close?.click(); });
    if (!m.hidden) focusModal(m);
});
document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    $$('[data-modal]').forEach((m) => { if (!m.hidden) $('[data-modal-close]', m)?.click(); });
});
$$('[data-modal-open]').forEach((b) => b.addEventListener('click', (e) => {
    const m = document.getElementById(b.dataset.modalOpen);
    if (!m) return;
    e.preventDefault();
    m.hidden = false;
    focusModal(m);
}));

// Klik tombol di dalam baris port tidak ikut memilih grafik port
$$('form[data-stop]').forEach((f) => f.addEventListener('click', (e) => e.stopPropagation()));
$$('[data-stop-row]').forEach((a) => a.addEventListener('click', (e) => e.stopPropagation()));

// Form maintenance: tampilkan isian sesuai cakupan
const scope = $('[data-scope]');
if (scope) {
    const syncScope = () => $$('[data-scope-show]').forEach((el) => { el.hidden = el.dataset.scopeShow !== scope.value; });
    scope.addEventListener('change', syncScope);
    syncScope();
}

// ---------- Form perangkat ----------
const form = $('[data-device-form]');
if (form) {
    const snmpOn = $('[data-toggle="snmp"]', form);
    const version = $('[data-toggle="v3"]', form);
    const sync = () => {
        $('[data-section="snmp"]', form).hidden = !snmpOn.checked;
        $('[data-section="v3"]', form).hidden = version.value !== '3';
        $('[data-section="v2"]', form).hidden = version.value === '3';
    };
    snmpOn.addEventListener('change', sync);
    version.addEventListener('change', sync);
    sync();

    const btn = $('[data-test-url]', form);
    const out = $('[data-test-result]', form);
    const line = (ok, title, detail) => {
        const d = document.createElement('div');
        d.innerHTML = `<span class="${ok ? 'ok' : 'bad'}">${ok ? '✓' : '✕'}</span><span><b></b><small></small></span>`;
        d.querySelector('b').textContent = title;
        d.querySelector('small').textContent = detail || '';
        out.appendChild(d);
    };
    btn.addEventListener('click', async () => {
        const fd = new FormData(form);
        const body = {
            host: fd.get('host'), device_id: fd.get('device_id') || null,
            ping_enabled: fd.get('ping_enabled') === '1', snmp_enabled: fd.get('snmp_enabled') === '1',
        };
        ['snmp_version', 'snmp_port', 'snmp_community', 'snmp_v3_user', 'snmp_v3_level', 'snmp_v3_auth_proto', 'snmp_v3_auth_pass', 'snmp_v3_priv_proto', 'snmp_v3_priv_pass']
            .forEach((k) => { body[k] = fd.get(k) || null; });
        if (!body.host) { out.textContent = 'Isi alamat IP / nama DNS dulu.'; return; }
        if (!body.ping_enabled && !body.snmp_enabled) { out.textContent = 'Aktifkan ping atau SNMP untuk diuji.'; return; }
        btn.disabled = true;
        out.textContent = 'Menguji (SNMP bisa sampai 10 detik bila perangkat tidak menjawab)';
        try {
            const r = await fetch(btn.dataset.testUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
                body: JSON.stringify(body),
            });
            const j = await r.json();
            out.textContent = '';
            if (!r.ok) {
                line(false, 'Uji gagal', j.error || j.message || `HTTP ${r.status}`);
                return;
            }
            if (j.ping) {
                const p = j.ping;
                if (p.error) line(false, 'Ping gagal', p.error);
                else if (p.ok) line(true, `Ping ${p.recv}/${p.sent} balasan`, `rata-rata ${p.avg_ms.toFixed(2).replace('.', ',')} ms, loss ${Math.round(p.loss_pct)}%`);
                else line(false, 'Ping tidak dibalas', 'Perangkat mati, rute salah, atau ICMP diblok firewall. Bila ICMP memang diblok, matikan ping dan andalkan SNMP.');
            }
            if (j.snmp) {
                const s = j.snmp;
                if (s.ok) {
                    line(true, `SNMP terbaca: ${s.sys_name || '(tanpa sysName)'}`, `uptime ${s.uptime || 'tidak diketahui'}, ${s.interfaces} port (${s.interfaces_up} up)`);
                    if (s.sys_descr) line(true, 'Deskripsi', s.sys_descr.split(/\r?\n/)[0].slice(0, 160));
                    const name = $('#name', form);
                    if (name && !name.value && s.sys_name) name.value = s.sys_name;
                } else {
                    line(false, 'SNMP gagal', s.error);
                }
            }
        } catch (e) {
            out.textContent = '';
            line(false, 'Tidak dapat menghubungi server', String(e));
        } finally {
            btn.disabled = false;
        }
    });
}

// ---------- Grafik perangkat ----------
const card = $('[data-chart-card]');
if (card) {
    const el = $('[data-chart]', card);
    const title = $('[data-chart-title]', card);
    let range = '24h';
    let port = null;
    let sensor = null; // {key, label, unit}
    let plot = null;
    let last = null;

    const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
    const bps = (v) => {
        if (v == null) return '';
        const u = [['Gbps', 1e9], ['Mbps', 1e6], ['Kbps', 1e3]].find(([, d]) => v >= d);
        return u ? `${(v / u[1]).toFixed(v / u[1] >= 100 ? 0 : 1)} ${u[0]}` : `${Math.round(v)} bps`;
    };

    // Format waktu Indonesia: 24 jam, tanggal dd/MM
    const two = (n) => String(n).padStart(2, '0');
    const hm = (d) => `${two(d.getHours())}.${two(d.getMinutes())}`;
    const dm = (d) => `${two(d.getDate())}/${two(d.getMonth() + 1)}`;
    const xValues = (u, splits, ax, space, incr) => splits.map((ts) => {
        const d = new Date(ts * 1000);
        return incr >= 86400 || (d.getHours() === 0 && d.getMinutes() === 0) ? dm(d) : hm(d);
    });
    const xLegend = (u, ts) => (ts == null ? '' : `${dm(new Date(ts * 1000))} ${hm(new Date(ts * 1000))}`);

    const ck = chartkit;
    let strip = null;
    const H = 240;
    const AX = 68; // lebar sumbu Y sama untuk grafik utama dan strip loss agar sumbu waktu sejajar
    const ms = (v) => (v == null ? 'tidak ada' : `${v < 10 ? v.toFixed(2) : v < 100 ? v.toFixed(1) : Math.round(v)} ms`.replace('.', ','));
    const pct = (v) => (v == null ? 'tidak ada' : `${Math.round(v)}%`);

    const draw = (data) => {
        last = data;
        plot?.destroy(); strip?.destroy(); plot = strip = null;
        el.replaceChildren();
        const s = data.series;
        const w = el.clientWidth;
        const xAxis = ck.axis({ values: ck.timeTicks(), space: 70 });
        const main = document.createElement('div');
        el.append(main);
        const empty = (cols) => {
            if (!cols.every((c) => c.every((v) => v == null))) return;
            const n = document.createElement('div'); n.className = 'empty'; n.textContent = 'Belum ada data untuk rentang ini.'; el.prepend(n);
        };

        if (sensor) {
            const unit = sensor.unit ? ` ${sensor.unit}` : '';
            const f = (v) => (v == null ? 'tidak ada' : `${String(+v.toFixed(2)).replace('.', ',')}${unit}`);
            const c = ck.color('accent');
            plot = new uPlot({
                ...ck.base(w, H), scales: { x: { time: true } },
                axes: [xAxis, ck.axis({ values: (u, vals) => vals.map((v) => `${String(v).replace('.', ',')}${unit}`), size: AX })],
                series: [{}, ck.line(sensor.label, c, { fill: ck.gradient(c, 0.18), spanGaps: true })],
                plugins: [ck.tooltip((u, i) => ({ title: ck.fmtDateTime(u.data[0][i]), rows: [{ label: sensor.label, value: f(u.data[1][i]), color: c }] }))],
            }, [data.t, s.value], main);
            ck.quiet(plot);
            empty([s.value]);
            return;
        }

        if (port !== null) {
            ck.legend(el, [{ label: 'Masuk, di atas nol', color: ck.color('series-in'), kind: 'area' }, { label: 'Keluar, di bawah nol', color: ck.color('series-out'), kind: 'area' }]);
            plot = ck.mirror(main, data.t, s.in, s.out, { uPlot, height: H });
            empty([s.in, s.out]);
            return;
        }

        // Latensi: garis RTT + pita sebaran min sampai maks. Packet loss di strip terpisah di bawahnya (bukan sumbu kedua).
        const c = ck.color('accent'); const cl = ck.color('crit');
        const mins = s.min || s.rtt.map(() => null); const maxs = s.max || s.rtt.map(() => null);
        const hasBand = maxs.some((v) => v != null);
        ck.legend(el, [{ label: 'RTT rata-rata', color: c }, ...(hasBand ? [{ label: 'Sebaran min sampai maks', color: c, kind: 'band' }] : []), { label: 'Packet loss', color: cl, kind: 'bar' }]);
        const sync = uPlot.sync(`dev-${card.dataset.url}`);
        const cursor = { ...ck.base(w, H).cursor, sync: { key: sync.key } };
        plot = new uPlot({
            ...ck.base(w, H - 50), cursor, padding: [8, 8, 10, 0],
            scales: { x: { time: true }, y: { range: (u, min, max) => [0, Math.max((max || 1) * 1.1, 1)] } },
            axes: [{ ...xAxis, show: false }, ck.axis({ values: (u, vals) => vals.map((v) => `${v} ms`), size: AX })],
            series: [{}, ck.line('RTT', c, { spanGaps: false }),
                { label: 'Min', stroke: 'transparent', width: 0, points: { show: false } },
                { label: 'Maks', stroke: ck.alpha(c, 0.25), width: 1, points: { show: false } }],
            bands: hasBand ? [{ series: [3, 2], fill: ck.alpha(c, 0.22) }] : [],
            plugins: [ck.tooltip((u, i) => {
                const rows = [{ label: 'RTT', value: ms(u.data[1][i]), color: c }];
                if (u.data[3][i] != null) rows.push({ label: 'Min sampai maks', value: `${ms(u.data[2][i])} sampai ${ms(u.data[3][i])}` });
                rows.push({ label: 'Packet loss', value: pct(s.loss[i]), color: cl });
                return { title: ck.fmtDateTime(u.data[0][i]), rows };
            })],
        }, [data.t, s.rtt, mins, maxs], main);
        ck.quiet(plot);
        const sd = document.createElement('div');
        sd.className = 'ck-strip';
        el.append(sd);
        strip = new uPlot({
            ...ck.base(w, 74), cursor: { ...cursor, points: { show: false } },
            scales: { x: { time: true }, y: { range: [0, 100] } },
            axes: [xAxis, ck.axis({ values: () => ['Loss'], splits: () => [50], size: AX, grid: { show: false } })],
            series: [{}, { label: 'Loss', stroke: cl, fill: ck.alpha(cl, 0.85), width: 0, points: { show: false }, paths: uPlot.paths.bars({ size: [1, 12], align: 0 }) }],
        }, [data.t, s.loss.map((v) => (v ? v : null))], sd);
        ck.quiet(strip);
        empty([s.rtt]);
    };

    const load = async () => {
        const u = new URL(card.dataset.url, location.origin);
        u.searchParams.set('range', range);
        if (port !== null) { u.searchParams.set('type', 'port'); u.searchParams.set('if', port); }
        if (sensor) { u.searchParams.set('type', 'sensor'); u.searchParams.set('key', sensor.key); }
        el.style.opacity = '.5';
        try {
            const r = await fetch(u, { headers: { Accept: 'application/json' } });
            if (r.ok) draw(await r.json());
        } finally {
            el.style.opacity = '';
        }
    };

    $$('[data-range]', card).forEach((b) => b.addEventListener('click', () => {
        range = b.dataset.range;
        $$('[data-range]', card).forEach((x) => x.classList.toggle('on', x === b));
        load();
    }));
    $$('[data-sensor]').forEach((row) => {
        const pick = () => {
            const same = sensor?.key === row.dataset.sensor;
            sensor = same ? null : { key: row.dataset.sensor, label: row.dataset.sensorLabel, unit: row.dataset.sensorUnit };
            port = null;
            $$('[data-port]').forEach((r) => r.classList.remove('sel'));
            $$('[data-sensor]').forEach((r) => r.classList.toggle('sel', !same && r === row));
            title.textContent = same ? 'Latensi & packet loss' : row.dataset.sensorLabel;
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            load();
        };
        row.addEventListener('click', pick);
        row.addEventListener('keydown', (e) => { if (e.key === 'Enter') pick(); });
    });
    $$('[data-port]').forEach((row) => {
        const pick = () => {
            const same = port === row.dataset.port;
            port = same ? null : row.dataset.port;
            sensor = null;
            $$('[data-sensor]').forEach((r) => r.classList.remove('sel'));
            $$('[data-port]').forEach((r) => r.classList.toggle('sel', !same && r === row));
            title.textContent = same ? 'Latensi & packet loss' : `Trafik ${row.dataset.portName}`;
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            load();
        };
        row.addEventListener('click', pick);
        row.addEventListener('keydown', (e) => { if (e.key === 'Enter') pick(); });
    });
    let rz;
    window.addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => last && draw(last), 150); });
    window.addEventListener('ant-theme', () => last && draw(last));
    load();
    setInterval(() => { if (!document.hidden) load(); }, 60000);
}

// ---------- Trafik live port (halaman perangkat) ----------
if (document.querySelector('[data-live-card]')) {
    import('./livetraffic.js').then(({ initLive }) => initLive());
}
if (document.querySelector('[data-mon]')) {
    import('./monitors.js').then(({ initMonitors }) => initMonitors());
}
if (document.querySelector('[data-graphs]')) {
    import('./graphs.js').then(({ initGraphs }) => initGraphs());
}
if (document.querySelector('[data-port-graphs]')) {
    import('./portgraphs.js').then(({ initPortGraphs }) => initPortGraphs());
}

// ---------- Ubah perangkat massal: centang semua, hitung yang dipilih, konfirmasi ----------
const bulk = $('form[data-bulk]');
if (bulk) {
    const boxes = () => $$('input[name="ids[]"][form="massal"]');
    const all = $('[data-check-all]');
    const btn = bulk.querySelector('[data-bulk-submit]');
    const count = bulk.querySelector('[data-bulk-count]');
    const picked = () => boxes().filter((b) => b.checked).length;
    const sync = () => {
        const n = picked();
        btn.disabled = n === 0;
        count.textContent = n ? n + ' perangkat dipilih' : 'Centang perangkat untuk mengubah beberapa sekaligus.';
        if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; }
    };
    all?.addEventListener('change', () => { boxes().forEach((b) => { b.checked = all.checked; }); sync(); });
    boxes().forEach((b) => b.addEventListener('change', sync));
    bulk.addEventListener('submit', (e) => {
        const act = bulk.querySelector('[name=action]');
        if (!window.confirm(act.selectedOptions[0].textContent + ' untuk ' + picked() + ' perangkat. Lanjutkan?')) e.preventDefault();
    });
    sync();
}

// ---------- Kode QR aktivasi 2FA (dibuat di browser dari URI otpauth; rahasia tidak dikirim ke layanan luar) ----------
const qrBox = $('[data-otpauth]');
if (qrBox) {
    import('qrcode-generator').then(({ default: qrcode }) => {
        const qr = qrcode(0, 'M');
        qr.addData(qrBox.dataset.otpauth);
        qr.make();
        qrBox.innerHTML = qr.createSvgTag({ cellSize: 4, margin: 2, scalable: true });
    });
}

// ---------- Alat diagnosa di halaman perangkat ----------
const toolsCard = $('[data-tools]');
if (toolsCard) {
    const out = $('[data-tool-out]', toolsCard);
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
    const num = (v, d = 1) => (v == null ? 'tidak ada' : Number(v).toFixed(d).replace('.', ','));
    const table = (head, rows) => {
        const t = el('table', 't'); const th = el('thead'); const tr = el('tr');
        head.forEach(([h, c]) => tr.append(el('th', c, h))); th.append(tr); t.append(th);
        const tb = el('tbody');
        rows.forEach((r) => { const x = el('tr'); r.forEach(([v, c]) => x.append(el('td', c, v))); tb.append(x); });
        t.append(tb); const w = el('div', 'table-wrap'); w.append(t); return w;
    };
    const render = (tool, r) => {
        out.replaceChildren();
        if (r.error) { out.append(el('p', 'verdict txt-warn', r.error)); return; }
        if (tool === 'ping') {
            const ok = r.recv > 0;
            out.append(el('p', 'verdict' + (r.loss_pct > 0 ? ' txt-warn' : ''), ok
                ? `${r.recv} dari ${r.sent} dibalas (loss ${num(r.loss_pct, 0)}%), RTT rata-rata ${num(r.avg_ms, 2)} ms, min ${num(r.min_ms, 2)}, maks ${num(r.max_ms, 2)}, jitter ${num(r.jitter_ms, 2)}`
                : `Tidak ada balasan dari ${r.target} (${r.sent} paket).`));
            out.append(table([['Paket', ''], ['RTT', 'num']], (r.rtts_ms || []).map((v, i) => [[`#${i + 1}`, ''], [v == null ? 'tidak dibalas' : `${num(v, 2)} ms`, 'num']])));
        } else if (tool === 'traceroute') {
            out.append(el('p', 'verdict' + (r.reached ? '' : ' txt-warn'), r.reached ? `Sampai di ${r.target} dalam ${r.hops.length} hop.` : `Belum sampai ke ${r.target}; hop terakhir yang menjawab adalah titik untuk diperiksa.`));
            out.append(table([['Hop', 'num'], ['Alamat', 'mono'], ['Waktu', 'num'], ['Keterangan', '']],
                r.hops.map((h) => [[String(h.ttl), 'num'], [h.address || 'tidak menjawab', 'mono'], [h.ms == null ? '' : `${num(h.ms, h.ms < 10 ? 2 : 1)} ms`, 'num'], [h.note || '', 'muted']])));
        } else {
            const txt = { open: `Port ${r.port} terbuka (${num(r.ms, 1)} ms).`, closed: `Port ${r.port} tertutup: ${r.detail}.`, timeout: `Port ${r.port}: ${r.detail}.` }[r.state] || `Port ${r.port}: ${r.detail || r.state}`;
            out.append(el('p', 'verdict' + (r.state === 'open' ? '' : ' txt-warn'), txt));
        }
    };
    $$('[data-tool]', toolsCard).forEach((b) => b.addEventListener('click', async () => {
        const tool = b.dataset.tool;
        const body = { tool };
        if (tool === 'port') body.port = Number($('[data-tool-port]', toolsCard).value);
        $$('[data-tool]', toolsCard).forEach((x) => { x.disabled = true; });
        out.replaceChildren(el('p', 'muted', tool === 'traceroute' ? 'Menjalankan traceroute, bisa sampai 30 detik' : 'Menjalankan'));
        try {
            const res = await fetch(toolsCard.dataset.url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body) });
            const j = await res.json().catch(() => ({}));
            if (!res.ok) { out.replaceChildren(el('p', 'verdict txt-warn', res.status === 429 ? 'Terlalu sering, tunggu sebentar.' : (j.error || j.message || `Gagal (${res.status})`))); return; }
            render(j.tool, j.result);
        } catch (e) {
            out.replaceChildren(el('p', 'verdict txt-warn', 'Tidak bisa menghubungi server.'));
        } finally {
            $$('[data-tool]', toolsCard).forEach((x) => { x.disabled = false; });
        }
    }));
}

// ---------- Halaman topologi ----------
const topoRoot = $('[data-topology]');
// Dipakai bersama peta (modul dimuat belakangan) dan form sambungan di popup
let topoMap = null;
let pickForLink = () => false;
let openLinkForm = () => {};
let showContextMenu = null;
let showEdgeMenu = null;
if (topoRoot) {
    import('./topology.js').then(({ createTopology, bps, STATE_LABEL }) => {
        const siteSel = $('[data-topo-site]', topoRoot);
        const extBox = $('[data-topo-ext]', topoRoot);
        try { if (extBox) extBox.checked = localStorage.getItem('ant-topo-ext') === '1'; } catch (e) { /* abaikan */ }
        try { siteSel.value = localStorage.getItem('ant-topo-site') || ''; } catch (e) { /* abaikan */ }
        const info = $('[data-topo-info]', topoRoot);
        const rowsEl = $('[data-topo-rows]', topoRoot);
        const cell = (text, cls) => { const td = document.createElement('td'); if (cls) td.className = cls; td.textContent = text ?? ''; return td; };
        const showInfo = (n) => {
            if (!n) return;
            const rows = [['Alamat', n.host], ['Site', n.site], ['Status', STATE_LABEL[n.state]], ['Penyebab', n.reason],
                ['RTT', n.rtt != null ? `${Number(n.rtt).toFixed(2).replace('.', ',')} ms` : null], ['Platform', n.platform]].filter(([, v]) => v);
            info.replaceChildren();
            const h = document.createElement('div'); h.style.cssText = 'font-weight:600;margin-bottom:8px'; h.textContent = n.label; info.appendChild(h);
            const dl = document.createElement('dl'); dl.className = 'facts';
            rows.forEach(([k, v]) => { const dt = document.createElement('dt'); dt.textContent = k; const dd = document.createElement('dd'); dd.textContent = v; dl.append(dt, dd); });
            info.appendChild(dl);
            if (n.url) { const a = document.createElement('a'); a.href = n.url; a.className = 'btn sm'; a.style.marginTop = '12px'; a.textContent = 'Buka detail perangkat'; info.appendChild(a); }
            else {
                const p = document.createElement('p'); p.className = 'muted'; p.textContent = 'Terlihat lewat LLDP/CDP tetapi tidak dipantau ANTAREJA. Tambahkan lewat menu Perangkat bila ini milik kita, atau sembunyikan bila milik pihak lain.'; info.appendChild(p);
                if (topoRoot.dataset.hideUrl) {
                    const b = document.createElement('button'); b.type = 'button'; b.className = 'btn sm'; b.style.marginTop = '12px'; b.textContent = 'Sembunyikan dari peta';
                    b.addEventListener('click', async () => {
                        b.disabled = true;
                        const r = await fetch(topoRoot.dataset.hideUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify({ label: n.label }) });
                        if (r.ok) { info.replaceChildren(); const s = document.createElement('span'); s.className = 'muted'; s.textContent = `${n.label} disembunyikan. Bisa ditampilkan lagi lewat tombol di atas peta setelah halaman dimuat ulang.`; info.appendChild(s); topo.load(); }
                        else { b.disabled = false; b.textContent = 'Gagal, coba lagi'; }
                    });
                    info.appendChild(b);
                }
            }
        };
        let topo = null;
        // Daftar sambungan: versi teks dari peta (bisa dibaca pembaca layar & keyboard)
        const renderRows = (g) => {
            const name = new Map(g.nodes.map((n) => [n.id, n]));
            const list = g.edges.slice().sort((a, b) => Number(b.down) - Number(a.down));
            if (!list.length) { rowsEl.replaceChildren(); const tr = document.createElement('tr'); tr.append(cell('Belum ada sambungan untuk tampilan ini.', 'empty')); tr.firstChild.colSpan = 8; rowsEl.append(tr); return; }
            rowsEl.replaceChildren(...list.map((e) => {
                const tr = document.createElement('tr');
                if (e.down) tr.className = 'is-down';
                const dev = (id) => {
                    const td = document.createElement('td'); td.className = 'name';
                    const n = name.get(id);
                    const b = document.createElement('button'); b.type = 'button'; b.className = 'linkbtn'; b.textContent = n?.label ?? id;
                    b.addEventListener('click', () => { switchView('map'); topo.focus(id); });
                    td.append(b);
                    return td;
                };
                const st = topo.edgeInfo(e);
                const badge = document.createElement('span');
                badge.className = `badge plain ${e.down ? 'crit' : st.state === 'penuh' ? 'crit' : st.state === 'padat' ? 'warn' : st.state === 'normal' ? 'ok' : ''}`;
                badge.textContent = st.state + (st.util != null ? ` ${st.util.toFixed(0)}%` : '');
                const tdS = document.createElement('td'); tdS.append(badge);
                tr.append(dev(e.from), cell(e.label_a || 'tidak diketahui', 'mono'), dev(e.to), cell(e.label_b || 'tidak diketahui', 'mono'),
                    cell(e.sources.join(', ').replace('induk', 'perangkat induk')), tdS,
                    cell(st.inB != null ? `${bps(st.inB)}bps` : '', 'num'), cell(st.outB != null ? `${bps(st.outB)}bps` : '', 'num'));
                return tr;
            }));
        };
        topo = createTopology($('[data-topo-canvas]', topoRoot), {
            dataUrl: () => `${topoRoot.dataset.url}?site=${siteSel.value}${extBox?.checked ? '&ext=1' : ''}`,
            liveUrl: topoRoot.dataset.liveUrl,
            positionsUrl: topoRoot.dataset.positionsUrl,
            live: true,
            onStats: (s) => { $('[data-topo-stats]', topoRoot).textContent = `${s.devices} perangkat, ${s.links} sambungan, ${s.down} down${s.unknown_neighbors ? `, ${s.unknown_neighbors} tetangga luar${extBox?.checked ? '' : ' (tidak ditampilkan)'}` : ''}`; },
            onData: renderRows,
            onCrowded: (c) => { $('[data-topo-crowded]', topoRoot).hidden = !c; },
            onSelect: (n) => { if (!pickForLink(n)) showInfo(n); },
            onContext: (n, ev) => showContextMenu?.(n, ev),
            onEdgeContext: (e, a, b, ev) => showEdgeMenu?.(e, a, b, ev),
        });
        topoMap = topo;
        const switchView = (v) => {
            $$('[data-topo-view]', topoRoot).forEach((b) => { const on = b.dataset.topoView === v; b.classList.toggle('on', on); b.setAttribute('aria-selected', on ? 'true' : 'false'); });
            $$('[data-topo-panel]', topoRoot).forEach((p) => { p.hidden = p.dataset.topoPanel !== v; });
            if (v === 'map') setTimeout(() => topo.network.redraw(), 0);
        };
        $$('[data-topo-view]', topoRoot).forEach((b) => b.addEventListener('click', () => switchView(b.dataset.topoView)));
        const legendBtn = $('[data-topo-legend]', topoRoot);
        const legend = $('[data-topo-legend-panel]', topoRoot);
        legendBtn.addEventListener('click', () => { legend.hidden = !legend.hidden; legendBtn.setAttribute('aria-expanded', String(!legend.hidden)); });
        topo.load().then(() => topo.startLive(5)).catch(() => {});
        topo.every(30);
        siteSel.addEventListener('change', () => { try { localStorage.setItem('ant-topo-site', siteSel.value); } catch (e) { /* abaikan */ } topo.load().then(() => topo.fit()); });
        extBox?.addEventListener('change', () => { try { localStorage.setItem('ant-topo-ext', extBox.checked ? '1' : '0'); } catch (e) { /* abaikan */ } topo.load().then(() => topo.fit()); });
        $('[data-topo-live]', topoRoot).addEventListener('change', (e) => (e.target.checked ? topo.startLive(5) : topo.stopLive()));
        const loadBox = $('[data-topo-load]', topoRoot);
        const loadScale = $('[data-topo-load-scale]', topoRoot);
        const setLoad = (on) => { topo.setLoadMode(on); if (loadScale) loadScale.hidden = !on; try { localStorage.setItem('ant-topo-load', on ? '1' : '0'); } catch (e) { /* abaikan */ } };
        if (loadBox) {
            try { loadBox.checked = localStorage.getItem('ant-topo-load') === '1'; } catch (e) { /* abaikan */ }
            setLoad(loadBox.checked);
            loadBox.addEventListener('change', () => setLoad(loadBox.checked));
        }
        $('[data-topo-fit]', topoRoot).addEventListener('click', () => topo.fit());
        $('[data-topo-unlock]', topoRoot)?.addEventListener('click', () => topo.setPhysics(true));
        // Mode sambungkan: klik dua perangkat di peta, lalu pilih port di popup tanpa meninggalkan peta
        const connectBtn = $('[data-topo-connect]', topoRoot);
        const hint = $('[data-topo-connect-hint]', topoRoot);
        let connecting = null; // null = mati, [] = menunggu perangkat pertama, [a] = menunggu perangkat kedua
        const setConnect = (state) => {
            connecting = state;
            connectBtn?.setAttribute('aria-pressed', state ? 'true' : 'false');
            connectBtn?.classList.toggle('primary', !!state);
            if (!hint) return;
            hint.hidden = !state;
            if (state) $('[data-topo-connect-text]', hint).textContent = state.length ? `${state[0].label} dipilih. Klik perangkat kedua.` : 'Klik perangkat pertama yang mau disambungkan.';
        };
        connectBtn?.addEventListener('click', () => setConnect(connecting ? null : []));
        $('[data-topo-connect-cancel]', topoRoot)?.addEventListener('click', () => { setConnect(null); topo.network.unselectAll(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && connecting) setConnect(null); });
        pickForLink = (n) => {
            if (!connecting) return false;
            if (!n || !/^\d+$/.test(String(n.id))) { $('[data-topo-connect-text]', hint).textContent = 'Perangkat itu belum terdaftar di ANTAREJA. Pilih perangkat lain.'; return true; }
            if (!connecting.length) { setConnect([n]); return true; }
            if (String(connecting[0].id) === String(n.id)) return true;
            const a = connecting[0];
            setConnect(null);
            openLinkForm(a.id, n.id);
            return true;
        };
        // Menu klik kanan di kartu perangkat
        const ctxMenu = document.createElement('div');
        ctxMenu.className = 'topo-menu';
        ctxMenu.setAttribute('role', 'menu');
        ctxMenu.hidden = true;
        document.body.appendChild(ctxMenu);
        const closeMenu = () => { ctxMenu.hidden = true; };
        document.addEventListener('click', (e) => { if (!ctxMenu.contains(e.target)) closeMenu(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMenu(); });
        window.addEventListener('scroll', closeMenu, { passive: true });
        window.addEventListener('resize', closeMenu);
        showContextMenu = (n, ev) => {
            if (!n) return;
            const items = [];
            const known = /^\d+$/.test(String(n.id));
            if (connectBtn && known) {
                if (connecting?.length && String(connecting[0].id) !== String(n.id)) {
                    const a = connecting[0];
                    items.push([`Sambungkan ${a.label} ke sini`, 'share', () => { setConnect(null); openLinkForm(a.id, n.id); }]);
                }
                items.push(['Sambungkan dari sini', 'share', () => setConnect([n])]);
            }
            if (n.url) items.push(['Buka detail perangkat', 'external', () => { window.location.href = n.url; }]);
            items.push(['Tampilkan info', 'info', () => showInfo(n)]);
            openMenu(n.label, items, ev);
        };
        showEdgeMenu = (e, a, b, ev) => {
            if (!connectBtn || e.external || !a || !b) return;
            const name = `${a.label} ke ${b.label}`;
            const auto = (e.sources || []).filter((s) => s !== 'manual');
            const SRC = { lldp: 'LLDP', cdp: 'CDP', mac: 'tabel MAC switch', induk: 'perangkat induk', wifi: 'link radio' };
            const autoText = [...new Set(auto.map((s) => SRC[s] || s.toUpperCase()))].join(', ');
            const items = [['Putuskan sambungan', 'x', async () => {
                const how = auto.length
                    ? `Garis ini terdeteksi otomatis dari ${autoText}, jadi disembunyikan dari peta dan tidak muncul lagi meski terbaca ulang.`
                    : 'Sambungan manual ini dihapus.';
                if (!window.confirm(`Putuskan ${name}?\n${how}\nKabel atau perangkatnya sendiri tidak diubah.`)) return;
                const fd = new FormData();
                fd.append('pair', e.pair);
                if (e.link_id) fd.append('link_id', e.link_id);
                fd.append('hide', auto.length ? '1' : '0');
                const stats = $('[data-topo-stats]', topoRoot);
                const post = () => fetch('/topologi/putus', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
                let r = await post();
                if (r.status === 419) {
                    const t = await fetch('/sesi/token', { headers: { Accept: 'application/json' } });
                    const tok = t.ok && !t.redirected ? (await t.json().catch(() => ({}))).token : null;
                    const m = document.querySelector('meta[name="csrf-token"]');
                    if (tok && m) { m.content = tok; r = await post(); }
                }
                const d = await r.json().catch(() => ({}));
                if (!r.ok) { if (stats) stats.textContent = d.message || `Gagal memutus (HTTP ${r.status}).`; return; }
                await topoMap.load().catch(() => {});
                document.querySelectorAll('.vis-tooltip').forEach((t) => { t.style.visibility = 'hidden'; });
                if (stats && d.message) stats.textContent = d.message;
            }]];
            openMenu(name, items, ev);
        };
        const openMenu = (title, items, ev) => {
            ctxMenu.replaceChildren();
            const head = document.createElement('div');
            head.className = 'topo-menu-hd';
            head.textContent = title;
            ctxMenu.appendChild(head);
            items.forEach(([label, , fn]) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.setAttribute('role', 'menuitem');
                b.textContent = label;
                b.addEventListener('click', () => { closeMenu(); fn(); });
                ctxMenu.appendChild(b);
            });
            document.querySelectorAll('.vis-tooltip').forEach((t) => { t.style.visibility = 'hidden'; });
            ctxMenu.hidden = false;
            const w = ctxMenu.offsetWidth;
            const h = ctxMenu.offsetHeight;
            ctxMenu.style.left = `${Math.min(ev.clientX, window.innerWidth - w - 8)}px`;
            ctxMenu.style.top = `${Math.min(ev.clientY, window.innerHeight - h - 8)}px`;
            ctxMenu.querySelector('button')?.focus({ preventScroll: true });
        };
        const save = $('[data-topo-save]', topoRoot);
        save?.addEventListener('click', async () => {
            save.disabled = true;
            try { await topo.savePositions(); save.textContent = 'Posisi tersimpan'; } catch (e) { save.textContent = 'Gagal menyimpan'; }
            setTimeout(() => { save.textContent = 'Simpan posisi'; save.disabled = false; }, 2000);
        });
    });

    // Form sambungan manual (popup): muat daftar port perangkat terpilih, simpan tanpa memuat ulang halaman
    const lf = $('[data-link-form]');
    const loadPorts = async (sel) => {
        const portSel = $(`[data-link-port="${sel.dataset.linkDevice}"]`, lf);
        portSel.innerHTML = '<option value="">(tidak diketahui)</option>';
        if (!sel.value) return;
        const r = await fetch(`${lf.dataset.portsUrl}/${sel.value}`, { headers: { Accept: 'application/json' } });
        if (!r.ok) return;
        (await r.json()).forEach((p) => { const o = document.createElement('option'); o.value = p.if_index; o.textContent = p.label; portSel.appendChild(o); });
    };
    $$('[data-link-device]', lf || document).forEach((sel) => sel.addEventListener('change', () => loadPorts(sel)));
    openLinkForm = (a, b) => {
        if (!lf) return;
        const modal = document.getElementById(lf.dataset.linkModal);
        $('[data-link-err]', lf).hidden = true;
        [['a', a], ['b', b]].forEach(([k, id]) => { const sel = $(`[data-link-device="${k}"]`, lf); sel.value = String(id); loadPorts(sel); });
        $('[name=note]', lf).value = '';
        if (modal) { modal.hidden = false; focusModal(modal); }
    };
    lf?.addEventListener('submit', async (e) => {
        if (!topoMap) return;
        e.preventDefault();
        const err = $('[data-link-err]', lf);
        const btn = $('button.primary', lf);
        btn.disabled = true;
        try {
            const send = () => fetch(lf.action, { method: 'POST', body: new FormData(lf), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            let r = await send();
            if (r.status === 419) {
                // Token di halaman sudah basi (halaman terbuka lama, atau login ulang di tab lain): ambil yang baru, kirim sekali lagi
                const t = await fetch('/sesi/token', { headers: { Accept: 'application/json' } });
                const tok = t.ok && !t.redirected ? (await t.json().catch(() => ({}))).token : null;
                if (!tok) {
                    err.textContent = 'Sesi login sudah habis. Muat ulang halaman lalu login lagi.';
                    err.hidden = false;
                    return;
                }
                document.querySelectorAll('input[name="_token"]').forEach((i) => { i.value = tok; });
                const m = document.querySelector('meta[name="csrf-token"]');
                if (m) m.content = tok;
                r = await send();
            }
            const d = await r.json().catch(() => ({}));
            if (!r.ok) {
                err.textContent = d.errors ? Object.values(d.errors).flat().join(' ') : (d.message || `Gagal menyimpan (HTTP ${r.status}).`);
                err.hidden = false;
                return;
            }
            const modal = document.getElementById(lf.dataset.linkModal);
            if (modal) $('[data-modal-close]', modal)?.click();
            await topoMap.load().catch(() => {});
            const stats = $('[data-topo-stats]', topoRoot);
            if (stats && d.message) stats.textContent = d.message;
        } catch (x) {
            err.textContent = 'Gagal menyimpan, periksa koneksi.';
            err.hidden = false;
        } finally { btn.disabled = false; }
    });
}

// ---------- CCTV ----------
const cctv = document.querySelector('[data-cctv]');
if (cctv) {
    import('./cctv.js').then(({ play }) => {
        // Snapshot tiap 10 detik (gambar dari sub-stream lewat /live/frame.jpeg)
        const refresh = () => {
            if (document.hidden) return;
            $$('img[data-snap]', cctv).filter((img) => !img.closest('.cam').hidden).forEach((img) => {
                const next = new Image();
                next.onload = () => { img.src = next.src; img.closest('.cam').classList.remove('nosignal'); };
                next.onerror = () => img.closest('.cam').classList.add('nosignal');
                next.src = `/live/frame.jpeg?src=${img.dataset.snap}&t=${Date.now()}`;
            });
        };
        refresh();
        setInterval(refresh, 10000);

        const modal = $('[data-cam-modal]');
        const video = $('video', modal);
        const status = $('[data-cam-status]', modal);
        let stop = null;
        let current = null;
        const open = async (camId, name, q) => {
            stop?.();
            current = { camId, name, q };
            $('[data-cam-title]', modal).textContent = name;
            $$('[data-q]', modal).forEach((b) => b.classList.toggle('primary', b.dataset.q === q));
            modal.hidden = false;
            status.textContent = 'Menyiapkan aliran';
            const r = await fetch(`/cctv/${camId}/live?q=${q}`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() } });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) { status.textContent = j.error || 'Gagal menyiapkan aliran'; return; }
            stop = play(video, j.src, (s) => { status.textContent = s; });
        };
        const close = () => { stop?.(); stop = null; modal.hidden = true; };
        $$('[data-cam]', cctv).forEach((el) => el.addEventListener('click', () => open(el.dataset.cam, el.dataset.camName, 'sub')));
        $$('[data-q]', modal).forEach((b) => b.addEventListener('click', () => current && open(current.camId, current.name, b.dataset.q)));
        $('[data-cam-close]', modal).addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
        document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); });

        // Cari kamera: saring kotak langsung saat mengetik (nama, site, perangkat, IP); Enter membuka bila tinggal satu
        const tiles = $$('[data-cam]', cctv);
        const filter = $('[data-cam-filter]');
        const count = $('[data-cam-count]');
        const none = $('[data-cam-none]');
        const shown = () => tiles.filter((el) => !el.hidden);
        const apply = (load) => {
            const words = filter.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
            tiles.forEach((el) => { el.hidden = !words.every((w) => el.dataset.camText.includes(w)); });
            const n = shown().length;
            count.hidden = !words.length;
            count.textContent = `${n} dari ${tiles.length} kamera cocok${n === 1 ? ', tekan Enter untuk membuka' : ''}`;
            none.hidden = n > 0;
            const u = new URL(location.href);
            if (words.length) u.searchParams.set('q', filter.value.trim()); else u.searchParams.delete('q');
            u.searchParams.delete('kamera');
            history.replaceState(null, '', u);
            if (load) refresh();
        };
        if (filter) {
            let t = null;
            filter.addEventListener('input', () => { clearTimeout(t); t = setTimeout(() => apply(true), 120); });
            filter.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                const s = shown();
                if (s.length === 1) open(s[0].dataset.cam, s[0].dataset.camName, 'sub');
            });
            if (filter.value.trim()) apply(false);
            if (!cctv.dataset.open) filter.focus();
        }
        // Dibuka dari halaman perangkat (?kamera=id): langsung live view
        const want = cctv.dataset.open && tiles.find((el) => el.dataset.cam === cctv.dataset.open);
        if (want) {
            want.scrollIntoView({ block: 'center' });
            open(want.dataset.cam, want.dataset.camName, 'sub');
        }
    });
}

// Halaman Log: muat ulang otomatis tiap 10 detik bila "Live" dicentang (hanya di halaman terbaru)
const logLive = $('[data-log-live]');
if (logLive) {
    const KEY = 'antareja.logLive';
    const first = !new URLSearchParams(location.search).has('before');
    try { logLive.checked = first && localStorage.getItem(KEY) === '1'; } catch { /* penyimpanan tidak tersedia */ }
    logLive.disabled = !first;
    let timer = null;
    const arm = () => {
        clearInterval(timer);
        if (logLive.checked) timer = setInterval(() => { if (!document.hidden) location.reload(); }, 10000);
    };
    logLive.addEventListener('change', () => {
        try { localStorage.setItem(KEY, logLive.checked ? '1' : '0'); } catch { /* abaikan */ }
        arm();
    });
    arm();
}

// Discovery: progres pemindaian & pilihan hasil
const disc = $('[data-disc]');
if (disc) {
    const tick = async () => {
        const r = await fetch(disc.dataset.disc, { headers: { Accept: 'application/json' } }).catch(() => null);
        if (!r || !r.ok) return;
        const s = await r.json();
        if (!['queued', 'running'].includes(s.status)) { location.reload(); return; }
        const pct = s.total ? Math.round((s.progress / s.total) * 100) : 2;
        $('[data-disc-bar]').style.width = `${Math.max(pct, 2)}%`;
        $('[data-disc-text]').textContent = `${s.progress} / ${s.total || '?'} alamat, ${s.found} menjawab`;
        $('[data-disc-status]').textContent = s.status === 'running' ? 'Berjalan' : 'Antre';
    };
    setInterval(() => { if (!document.hidden) tick(); }, 2000);
}
const discForm = $('[data-disc-form]');
if (discForm) {
    const boxes = $$('input[name="pick[]"]', discForm);
    const all = $('[data-disc-all]', discForm);
    const sync = () => {
        const n = boxes.filter((b) => b.checked).length;
        const cnt = $('[data-disc-n]', discForm);
        if (cnt) cnt.textContent = n;
        $$('[data-disc-add], [data-disc-ign]', discForm).forEach((b) => { b.disabled = n === 0; });
        if (all) { all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length; }
    };
    boxes.forEach((b) => b.addEventListener('change', sync));
    all?.addEventListener('change', () => { boxes.forEach((b) => { b.checked = all.checked; }); sync(); });
    sync();
}

// Laporan terjadwal: pratinjau dalam iframe sandbox
const pvModal = $('[data-preview-modal]');
if (pvModal) {
    const frame = $('[data-preview-frame]', pvModal);
    const close = () => { pvModal.hidden = true; frame.removeAttribute('src'); };
    $$('[data-preview]').forEach((b) => b.addEventListener('click', () => {
        $('[data-preview-title]', pvModal).textContent = `Pratinjau ${b.dataset.title}`;
        frame.src = b.dataset.preview;
        pvModal.hidden = false;
    }));
    $('[data-preview-close]', pvModal).addEventListener('click', close);
    pvModal.addEventListener('click', (e) => { if (e.target === pvModal) close(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !pvModal.hidden) close(); });
}

// Peta lokasi
const mapEl = $('[data-map]');
if (mapEl) {
    import('./map.js').then(({ createMap }) => {
        const panel = $('[data-map-panel]');
        const sel = $('[data-map-target]');
        const msg = $('[data-map-msg]');
        const clearBtn = $('[data-map-clear]');
        const say = (t, bad = false) => { if (msg) { msg.textContent = t; msg.style.color = bad ? 'var(--crit)' : ''; } };
        const target = () => { const [type, id] = (sel?.value || '').split(':'); return type ? { type, id: +id } : null; };
        const m = createMap(mapEl, { csrf, onSelect: (v) => { if (sel) { sel.value = v; sel.dispatchEvent(new Event('change')); } } });
        const at = $('[data-map-at]');
        const refresh = async () => { const j = await m.load(); if (j && at) at.textContent = `Diperbarui ${j.at}`; };
        refresh();
        setInterval(() => { if (!document.hidden) refresh(); }, 30000);
        const put = async (lat, lng) => {
            const t = target();
            if (!t) { say('Pilih site atau perangkat dulu.', true); return; }
            try {
                await m.save(t.type, t.id, lat, lng);
                const o = sel.selectedOptions[0];
                o.dataset.lat = lat ?? ''; o.dataset.lng = lng ?? '';
                o.textContent = o.textContent.replace(/, (belum|✓)$/, '') + (lat === null ? (t.type === 'site' ? ', belum' : '') : (t.type === 'device' ? ', ✓' : ''));
                clearBtn.disabled = lat === null;
                say(lat === null ? 'Posisi dihapus.' : (m.plan ? `Tersimpan di denah (x ${Math.round(lng)}, y ${Math.round(m.plan.h - lat)})` : `Tersimpan: ${lat}, ${lng}`));
            } catch (e) { say(`Gagal menyimpan: ${e.message}`, true); }
        };
        m.onClick((lat, lng) => put(lat, lng));
        if (panel && !panel.hidden) { // dibuka otomatis bila ada galat validasi (mis. unggah denah)
            $('[data-map-edit]')?.classList.add('primary');
            m.setEditing(true);
        }
        $('[data-map-edit]')?.addEventListener('click', (e) => {
            const on = panel.hidden;
            panel.hidden = !on;
            e.currentTarget.classList.toggle('primary', on);
            m.setEditing(on);
        });
        sel?.addEventListener('change', () => {
            const o = sel.selectedOptions[0];
            const has = o && o.dataset.lat !== '' && o.dataset.lat !== undefined;
            clearBtn.disabled = !has;
            if (has) m.focus(+o.dataset.lat, +o.dataset.lng);
            say(sel.value ? 'Klik lokasinya di peta, atau geser penandanya.' : '');
        });
        $('[data-map-apply]')?.addEventListener('click', () => {
            const v = $('[data-map-coord]').value.trim().match(/^(-?\d+(?:\.\d+)?)\s*[,; ]\s*(-?\d+(?:\.\d+)?)$/);
            if (!v || Math.abs(+v[1]) > 90 || Math.abs(+v[2]) > 180) { say('Format koordinat: lintang, bujur, mis. -2.123456, 115.654321', true); return; }
            put(+(+v[1]).toFixed(6), +(+v[2]).toFixed(6)).then(() => m.focus(+v[1], +v[2]));
        });
        clearBtn?.addEventListener('click', () => { if (confirm('Hapus posisi ini dari peta?')) put(null, null); });
        // Form area coverage: isi nilai tersimpan saat perangkat dipilih
        const covDev = $('[data-cov-dev]');
        const covFill = () => {
            const o = covDev.selectedOptions[0];
            if (!o || !o.value) return;
            const f = covDev.form;
            f.coverage_m.value = o.dataset.r || ''; f.coverage_azimuth.value = o.dataset.az || ''; f.coverage_beam.value = o.dataset.beam || ''; f.coverage_env.value = o.dataset.env || 'indoor';
        };
        covDev?.addEventListener('change', covFill);
        if (covDev && !covDev.form.querySelector('.is-err')) covFill();
    });
}

// Ringkasan: atur tampilan (urutan, tampil/sembunyi, lebar) per pengguna
const dashPanel = $('[data-dash-panel]');
if (dashPanel) {
    const btn = $('[data-dash-edit]');
    const list = $('[data-dash-list]', dashPanel);
    const toggle = (open) => {
        dashPanel.hidden = !open;
        btn.setAttribute('aria-expanded', String(open));
        btn.classList.toggle('primary', open);
        if (open) dashPanel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };
    btn.addEventListener('click', () => toggle(dashPanel.hidden));
    $('[data-dash-cancel]', dashPanel).addEventListener('click', () => toggle(false));
    list.addEventListener('click', (e) => {
        const b = e.target.closest('[data-up], [data-down]');
        if (!b) return;
        const li = b.closest('li');
        if (b.hasAttribute('data-up') && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
        if (b.hasAttribute('data-down') && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
        b.focus();
    });
}

// Tombol salin (mis. tautan status baru)
$$('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
    const src = b.dataset.copy ? $(b.dataset.copy) : $('[data-copy-src]');
    if (!src) return;
    src.select();
    try { await navigator.clipboard.writeText(src.value); } catch { document.execCommand?.('copy'); }
    b.textContent = 'Tersalin ✓';
    setTimeout(() => { b.textContent = 'Salin'; }, 2000);
}));

// Kotak centang yang menampilkan/menyembunyikan bagian lain (mis. frasa sandi ekspor)
$$('[data-toggle-target]').forEach((cb) => {
    const t = $(cb.dataset.toggleTarget);
    const sync = () => { if (t) t.hidden = !cb.checked; };
    cb.addEventListener('change', sync);
    sync();
});

// Grafik flow (halaman Flow trafik)
if (document.querySelector('[data-flow-chart]')) {
    import('./flowchart.js').then(({ initFlowChart }) => initFlowChart());
}

// Grafik laporan SLA link ISP
if (document.querySelector('[data-isp-report]')) {
    import('./ispsla.js').then(({ initIspSla }) => initIspSla());
}

// Daftar centang dengan saringan (tambah kamera massal): saring teks, centang yang tampil, hitung terpilih
$$('[data-pick-list]').forEach((form) => {
    const rows = $$('[data-pick-row]', form);
    const count = form.querySelector('[data-pick-count]');
    const sync = () => { count.textContent = `${rows.filter((r) => r.querySelector('input').checked).length} dipilih`; };
    form.querySelector('[data-pick-filter]')?.addEventListener('input', (e) => {
        const q = e.target.value.trim().toLowerCase();
        rows.forEach((r) => { r.hidden = q !== '' && !r.dataset.text.includes(q); });
    });
    form.querySelector('[data-pick-all]')?.addEventListener('click', () => { rows.forEach((r) => { if (!r.hidden) r.querySelector('input').checked = true; }); sync(); });
    form.querySelector('[data-pick-none]')?.addEventListener('click', () => { rows.forEach((r) => { r.querySelector('input').checked = false; }); sync(); });
    form.addEventListener('change', sync);
    sync();
});

// Saring baris tabel (Kelola kamera): teks + kondisi; diingat selama tab terbuka supaya tetap ada setelah Ubah/Simpan
$$('[data-row-filter-card]').forEach((card) => {
    const input = card.querySelector('[data-row-filter]');
    const state = card.querySelector('[data-row-state]');
    if (!input) return;
    const rows = $$('[data-row]', card);
    const count = card.querySelector('[data-row-count]');
    const none = card.querySelector('[data-row-none]');
    const KEY = `antareja.filter.${location.pathname}`;
    const apply = () => {
        const words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const st = state?.value || '';
        let n = 0;
        rows.forEach((r) => {
            const ok = words.every((w) => r.dataset.text.includes(w)) && (!st || r.dataset.state === st || r.dataset.state2 === st);
            r.hidden = !ok;
            if (ok) n++;
        });
        count.textContent = n === rows.length ? `${rows.length}` : `${n} dari ${rows.length}`;
        if (none) none.hidden = n > 0;
        try { sessionStorage.setItem(KEY, JSON.stringify([input.value, st])); } catch { /* abaikan */ }
    };
    try {
        const [q, st] = JSON.parse(sessionStorage.getItem(KEY) || '["", ""]');
        input.value = q || input.value || '';
        if (state) state.value = st || '';
    } catch { /* abaikan */ }
    input.addEventListener('input', apply);
    state?.addEventListener('change', apply);
    apply();
});

// Pilihan port mengikuti perangkat terpilih (mis. Atur link ISP): data-port-src="<id select port>"
$$('[data-port-src]').forEach((sel) => sel.addEventListener('change', async () => {
    const portSel = document.getElementById(sel.dataset.portSrc);
    if (!portSel) return;
    const keep = portSel.options[0];
    portSel.replaceChildren(keep);
    if (!sel.value) return;
    const r = await fetch(`${sel.dataset.portsUrl}/${sel.value}`, { headers: { Accept: 'application/json' } });
    if (!r.ok) return;
    (await r.json()).forEach((p) => { const o = document.createElement('option'); o.value = p.if_index; o.textContent = p.label; portSel.appendChild(o); });
}));

// Popup ACK / ubah (details.ack) di dalam tabel: tabel bisa digulir ke samping sehingga popup terpotong dan memunculkan
// scrollbar kecil. Saat dibuka, popup dilepas dari tabel (position fixed) dan ditaruh di bawah tombolnya, atau di
// atasnya bila ruang di bawah tidak cukup. Ditutup saat klik di luar, Esc, atau halaman digulir.
{
    const place = (d) => {
        const pop = d.querySelector('.ack-pop, .pop');
        if (!pop || !d.closest('.table-wrap') || window.innerWidth <= 560) return;
        const r = d.querySelector('summary').getBoundingClientRect();
        pop.style.position = 'fixed';
        pop.style.right = `${Math.max(8, window.innerWidth - r.right)}px`;
        pop.style.left = 'auto';
        pop.style.bottom = 'auto';
        const h = pop.offsetHeight;
        const below = r.bottom + 6;
        pop.style.top = `${below + h > window.innerHeight - 8 && r.top - 6 - h > 8 ? r.top - 6 - h : below}px`;
    };
    const closeAll = (except) => $$('details.ack[open]').forEach((d) => { if (d !== except) d.open = false; });
    document.addEventListener('toggle', (e) => {
        const d = e.target;
        if (!(d instanceof HTMLDetailsElement) || !d.classList.contains('ack') || !d.open) return;
        closeAll(d);
        place(d);
        d.querySelector('.ack-pop input:not([type=hidden]), .ack-pop select, .ack-pop textarea')?.focus();
    }, true);
    document.addEventListener('click', (e) => { if (!e.target.closest('details.ack')) closeAll(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAll(); });
    const onMove = () => $$('details.ack[open]').forEach((d) => { if (d.querySelector('.ack-pop, .pop')?.style.position === 'fixed') d.open = false; });
    window.addEventListener('resize', onMove);
    document.addEventListener('scroll', (e) => { if (!e.target.closest?.('details.ack')) onMove(); }, true);
}

// Hapus banyak (Kelola kamera): centang baris yang sedang tampil, tombol hapus menunjukkan jumlahnya
$$('[data-check-visible]').forEach((btn) => {
    const form = btn.closest('form');
    const card = btn.closest('[data-row-filter-card]') || document;
    const boxes = () => $$(`input[type=checkbox][form="${form.id}"]`, card);
    const sync = () => {
        const n = boxes().filter((b) => b.checked).length;
        form.querySelector('[data-check-n]').textContent = n;
        form.querySelector('[data-check-submit]').disabled = n === 0;
    };
    btn.addEventListener('click', () => {
        const vis = boxes().filter((b) => !b.closest('[data-row]')?.hidden);
        const all = vis.length > 0 && vis.every((b) => b.checked);
        vis.forEach((b) => { b.checked = !all; });
        btn.textContent = all ? 'Centang yang tampil' : 'Batalkan centang';
        sync();
    });
    card.addEventListener('change', sync);
    // baris yang disembunyikan filter tidak ikut terhapus
    form.addEventListener('submit', () => { boxes().forEach((b) => { if (b.closest('[data-row]')?.hidden) b.checked = false; }); });
    sync();
});

// Daftar pilihan ganda: tampilkan yang terpilih sebagai label dengan tombol Hapus di atas daftarnya.
document.querySelectorAll('[data-chips]').forEach((box) => {
    const sel = document.getElementById(box.dataset.chips);
    if (!sel) return;
    const draw = () => {
        box.replaceChildren();
        const on = [...sel.selectedOptions];
        if (!on.length) {
            const e = document.createElement('span');
            e.className = 'muted';
            e.textContent = 'Belum ada yang dipilih.';
            box.append(e);
            return;
        }
        on.forEach((o) => {
            const c = document.createElement('span');
            c.className = 'chip';
            c.append(o.textContent);
            const x = document.createElement('button');
            x.type = 'button';
            x.textContent = 'Hapus';
            x.setAttribute('aria-label', `Hapus ${o.textContent}`);
            x.addEventListener('click', () => { o.selected = false; draw(); });
            c.append(x);
            box.append(c);
        });
        if (on.length > 1) {
            const all = document.createElement('button');
            all.type = 'button';
            all.className = 'btn sm';
            all.textContent = 'Hapus semua';
            all.addEventListener('click', () => { [...sel.options].forEach((o) => { o.selected = false; }); draw(); });
            box.append(all);
        }
    };
    sel.addEventListener('change', draw);
    draw();
});

// Tombol "Tambah baris": salin baris terakhir tabel tepat di atasnya, nomor indeks name[...] dinaikkan, isian dikosongkan.
document.querySelectorAll('[data-add-row]').forEach((btn) => {
    const body = btn.previousElementSibling?.querySelector('[data-rows]');
    if (!body) return;
    const max = Number(btn.dataset.max || 50);
    const sync = () => { btn.hidden = body.querySelectorAll('[data-row]').length >= max; };
    btn.addEventListener('click', () => {
        const rows = body.querySelectorAll('[data-row]');
        const last = rows[rows.length - 1];
        if (!last || rows.length >= max) return;
        const row = last.cloneNode(true);
        const n = rows.length;
        row.querySelectorAll('[name]').forEach((f) => {
            f.name = f.name.replace(/\[\d+\]/, `[${n}]`);
            if (f.tagName === 'SELECT') f.selectedIndex = f.dataset.keep === undefined ? 0 : f.selectedIndex;
            else f.value = '';
            if (f.getAttribute('aria-label')) f.setAttribute('aria-label', f.getAttribute('aria-label').replace(/\d+$/, String(n + 1)));
        });
        row.querySelectorAll('.field-error, .err').forEach((e) => e.remove());
        body.append(row);
        row.querySelector('input, select')?.focus();
        sync();
    });
    sync();
});
