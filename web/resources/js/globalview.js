// Global view: problem terkini, ping WAN, uptime (tiap 15 detik) dan grafik bandwidth (tiap menit), tanpa muat ulang.
import uPlot from 'uplot';
import * as ck from './chartkit.js';

const $ = (s, el = document) => el.querySelector(s);
const root = $('[data-gv]');
const el = (tag, cls, text) => {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.textContent = text;
    return e;
};

let lastOk = Date.now();
let serverSkew = 0;
let uptimes = [];
const SEV = { disaster: 'Disaster', high: 'High', average: 'Average', warning: 'Warning', info: 'Info' };

const dur = (s) => {
    s = Math.max(0, Math.floor(s));
    const d = Math.floor(s / 86400);
    const h = Math.floor((s % 86400) / 3600);
    const m = Math.floor((s % 3600) / 60);
    if (d) return `${d} hari ${h} jam`;
    if (h) return `${h} jam ${m} menit`;
    return `${m} menit ${s % 60} detik`;
};
const two = (n) => String(n).padStart(2, '0');
const uptimeText = (s) => {
    const d = Math.floor(s / 86400);
    return `${d} hari, ${two(Math.floor((s % 86400) / 3600))}.${two(Math.floor((s % 3600) / 60))}.${two(s % 60)}`;
};
const nowS = () => Date.now() / 1000 + serverSkew;

const fetchJson = async (url) => {
    const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (r.status === 401 || r.status === 419 || r.redirected) { $('[data-overlay]').hidden = false; throw new Error('sesi'); }
    if (!r.ok) throw new Error(String(r.status));
    $('[data-overlay]').hidden = true;
    return r.json();
};

function renderProblems(list) {
    const tb = $('[data-problems]');
    $('[data-prob-n]').textContent = list.length ? String(list.length) : '';
    tb.replaceChildren();
    if (!list.length) {
        const tr = el('tr');
        const td = el('td', 'gv-none', 'Tidak ada problem aktif. Semua normal.');
        td.colSpan = 4;
        tr.append(td);
        tb.append(tr);
        return;
    }
    list.forEach((p) => {
        const tr = el('tr', p.sup ? 'is-sup' : '');
        tr.append(el('td', 'gv-at', p.at));
        const host = el('td', 'gv-host');
        const a = el('a', '', p.host);
        a.href = `${root.dataset.devUrl}/${p.dev}`;
        host.append(a);
        tr.append(host);
        const t = el('td', `gv-sev sev-${p.sev}`);
        t.title = `${SEV[p.sev] || p.sev}${p.sup ? `, ${p.sup}` : ''}${p.ack ? ', sudah ACK' : ''}`;
        t.append(el('span', '', p.title));
        if (p.ack) t.append(el('small', 'gv-ack', 'ACK'));
        tr.append(t);
        tr.append(el('td', 'gv-dur', dur(nowS() - p.start)));
        tr.dataset.start = p.start;
        tb.append(tr);
    });
}

function renderPing(list) {
    const box = $('[data-ping]');
    box.replaceChildren();
    box.closest('.n-panel').hidden = !list.length; // tanpa perangkat ping, panelnya disembunyikan
    root.classList.toggle('no-ping', !list.length);
    if (!list.length) return;
    list.forEach((d) => {
        const t = el('a', `gv-tile ${d.state}`);
        t.href = `${root.dataset.devUrl}/${d.id}`;
        t.title = `${d.name} (${d.host})${d.loss ? `, loss ${d.loss}%` : ''}`;
        t.append(el('span', 'nm', d.name));
        const v = d.state === 'down' ? 'DOWN' : d.rtt == null ? 'tidak ada' : `${d.rtt.toLocaleString('id-ID', { maximumFractionDigits: 2 })} ms`;
        t.append(el('b', 'v', v));
        t.append(el('small', 'lb', d.state === 'down' ? 'tidak menjawab ping' : d.loss ? `waktu respons ping, loss ${d.loss}%` : 'waktu respons ping'));
        box.append(t);
    });
}

function renderUptime(list) {
    const box = $('[data-uptime]');
    $('[data-up-panel]').hidden = !list.length;
    root.classList.toggle('no-uptime', !list.length);
    uptimes = list.map((d) => ({ ...d, at: nowS() }));
    box.replaceChildren();
    uptimes.forEach((d) => {
        const r = el('a', `gv-uprow ${d.state}`);
        r.href = `${root.dataset.devUrl}/${d.id}`;
        r.append(el('span', 'nm', d.name));
        r.append(el('b', 'v', d.state === 'down' ? 'DOWN' : d.base == null ? 'tidak ada data' : uptimeText(d.base)));
        r.dataset.k = d.id;
        box.append(r);
    });
}

async function refresh() {
    try {
        const d = await fetchJson(root.dataset.url);
        serverSkew = d.now - Date.now() / 1000;
        renderProblems(d.problems);
        renderPing(d.ping);
        renderUptime(d.uptime);
        lastOk = Date.now();
    } catch { /* coba lagi di putaran berikut */ }
}

// ---- grafik ----
const plots = [];
let graphData = null;
const stat = (a) => {
    const v = (a || []).filter((x) => x != null);
    if (!v.length) return null;
    return { min: Math.min(...v), avg: v.reduce((s, x) => s + x, 0) / v.length, max: Math.max(...v), last: v[v.length - 1] };
};
const ms = (v) => (v == null ? 'tidak ada' : `${v.toLocaleString('id-ID', { maximumFractionDigits: 1 })} ms`);

function card(p, t, isTotal = false) {
    const c = el('div', `n-panel gv-graph${isTotal ? ' total' : ''}`);
    const h = el('h2', '', p.title);
    if (p.cap && !isTotal) h.append(el('small', 'cap', `kapasitas ${ck.bps(p.cap)}`));
    c.append(h);
    if (p.port) c.append(el('div', 'gv-port', p.port));
    const plotEl = el('div', 'gv-plot');
    c.append(plotEl);
    const table = el('table', 'gv-legend');
    const hd = el('tr');
    ['', 'sekarang', 'min', 'rata-rata', 'maks'].forEach((x) => hd.append(el('th', '', x)));
    table.append(hd);
    const row = (label, k, s, fmt) => {
        const tr = el('tr');
        const td = el('td', 'k');
        const i = el('i');
        i.style.background = `var(--color-${k})`;
        td.append(i, document.createTextNode(label));
        tr.append(td);
        [s?.last, s?.min, s?.avg, s?.max].forEach((v) => tr.append(el('td', '', s ? fmt(v) : 'tidak ada')));
        table.append(tr);
    };
    row('Masuk', 'series-in', stat(p.in), ck.bps);
    row('Keluar', 'series-out', stat(p.out), ck.bps);
    if (p.lat) row('Latensi ping', 'warn', stat(p.lat), ms);
    c.append(table);
    $('[data-graphs]').append(c);
    if (!p.in && !p.out) {
        plotEl.append(el('div', 'empty', 'Belum ada data trafik untuk rentang ini.'));
        return;
    }
    const empty = t.map(() => null);
    requestAnimationFrame(() => plots.push(ck.mirror(plotEl, t, p.in || empty, p.out || empty, { uPlot, height: plotEl.clientHeight || 150, compact: true })));
}

function drawGraphs() {
    plots.splice(0).forEach((p) => p.destroy());
    const box = $('[data-graphs]');
    box.replaceChildren();
    const d = graphData;
    if (!d) return;
    if (!d.panels.length) {
        const c = el('div', 'n-panel gv-graph gv-hint');
        c.append(el('h2', '', 'Grafik bandwidth'));
        c.append(el('p', '', 'Belum ada grafik. Isi port ISP di Laporan, SLA link ISP, atau pilih port uplink di Atur isi.'));
        box.append(c);
        return;
    }
    if (d.total) card({ ...d.total, port: `Jumlah ${d.total.count} link ISP` }, d.t, true);
    d.panels.forEach((p) => card(p, d.t));
}

async function loadGraphs() {
    const u = new URL(root.dataset.graphUrl, location.origin);
    u.searchParams.set('range', $('[data-range]').value);
    try {
        graphData = await fetchJson(u);
        drawGraphs();
    } catch { /* grafik lama tetap tampil */ }
}

// ---- jam, durasi berjalan, layar penuh ----
function tick() {
    const now = new Date();
    $('[data-clock]').textContent = now.toLocaleTimeString('id-ID', { hour12: false });
    $('[data-date]').textContent = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const age = (Date.now() - lastOk) / 1000;
    const live = $('[data-live]');
    live.className = `n-live${age > 90 ? ' lost' : age > 40 ? ' stale' : ''}`;
    $('span', live).textContent = age > 90 ? 'Terputus' : age > 40 ? 'Tertunda' : 'Live';
    document.querySelectorAll('[data-problems] tr[data-start]').forEach((tr) => { tr.lastChild.textContent = dur(nowS() - Number(tr.dataset.start)); });
    uptimes.forEach((d) => {
        if (d.base == null || d.state === 'down') return;
        const r = document.querySelector(`[data-uptime] [data-k="${d.id}"] .v`);
        if (r) r.textContent = uptimeText(Math.floor(d.base + nowS() - d.at));
    });
}

const fs = () => (document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen().catch(() => {}));
$('[data-fs]').addEventListener('click', fs);
document.addEventListener('keydown', (e) => { if ((e.key === 'f' || e.key === 'F') && e.target === document.body) fs(); });
$('[data-range]').addEventListener('change', loadGraphs);
let rz;
window.addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(drawGraphs, 250); });

tick();
refresh();
loadGraphs();
setInterval(tick, 1000);
setInterval(() => { if (!document.hidden) refresh(); }, 15000);
setInterval(() => { if (!document.hidden) loadGraphs(); }, 60000);
