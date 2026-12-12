// Gaya grafik bersama (uPlot): sumbu dan grid samar, tanpa titik, keterangan warna statis di atas grafik,
// dan tooltip yang mengikuti kursor (waktu + nilai tiap seri). Warna diambil dari token CSS.
const css = (v) => getComputedStyle(document.documentElement).getPropertyValue(v).trim();
export const color = (name) => css(`--color-${name}`);

/** Warna dengan alfa, dari hex token. */
export const alpha = (hex, a) => {
    const h = hex.replace('#', '');
    if (h.length !== 6) return hex;
    const n = parseInt(h, 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
};

/** Isian area bergradasi ke bawah. */
export const gradient = (hex, top = 0.28, bottom = 0.02) => (u) => {
    const g = u.ctx.createLinearGradient(0, u.bbox.top, 0, u.bbox.top + u.bbox.height);
    g.addColorStop(0, alpha(hex, top));
    g.addColorStop(1, alpha(hex, bottom));
    return g;
};

/** Sumbu samar: label abu, grid tipis, tanpa garis tick. */
export const axis = (extra = {}) => ({
    stroke: color('muted'),
    font: `12px ${css('--font-body') || 'sans-serif'}`,
    grid: { stroke: alpha(color('rule') || '#888888', 0.9), width: 1 },
    ticks: { show: false },
    gap: 6,
    ...extra,
});

const two = (n) => String(n).padStart(2, '0');
export const fmtTime = (ts, withSec = false) => {
    const d = new Date(ts * 1000);
    return `${two(d.getHours())}.${two(d.getMinutes())}${withSec ? `.${two(d.getSeconds())}` : ''}`;
};
export const fmtDateTime = (ts) => {
    const d = new Date(ts * 1000);
    return `${two(d.getDate())}/${two(d.getMonth() + 1)} ${fmtTime(ts)}`;
};
/** Label sumbu waktu: jam.menit, tanggal saat lewat tengah malam atau rentang harian. */
export const timeTicks = (withSec = false) => (u, splits, ax, space, incr) => splits.map((ts) => {
    const d = new Date(ts * 1000);
    if (incr >= 86400 || (!withSec && d.getHours() === 0 && d.getMinutes() === 0)) return `${two(d.getDate())}/${two(d.getMonth() + 1)}`;
    return fmtTime(ts, withSec && incr < 60);
});

/**
 * Keterangan warna statis di atas grafik.
 * @param {HTMLElement} host
 * @param {{label:string, color:string, kind?:'line'|'area'|'band'|'bar'}[]} items
 */
export function legend(host, items) {
    host.querySelector('.ck-legend')?.remove();
    if (items.length < 2) return;
    const box = document.createElement('div');
    box.className = 'ck-legend';
    items.forEach((it) => {
        const s = document.createElement('span');
        const i = document.createElement('i');
        i.className = `ck-key k-${it.kind || 'line'}`;
        i.style.setProperty('--k', it.color);
        s.append(i, document.createTextNode(it.label));
        box.append(s);
    });
    host.prepend(box);
}

/**
 * Plugin tooltip: kotak kecil di dekat kursor.
 * @param {(u:uPlot, idx:number) => {title:string, rows:{label:string,value:string,color?:string}[]}|null} content
 */
export function tooltip(content) {
    let tip;
    return {
        hooks: {
            init: (u) => {
                tip = document.createElement('div');
                tip.className = 'ck-tip';
                tip.hidden = true;
                u.over.append(tip);
                u.over.addEventListener('mouseleave', () => { tip.hidden = true; });
            },
            setCursor: (u) => {
                const { idx, left, top } = u.cursor;
                const c = idx == null ? null : content(u, idx);
                if (!c || left == null || left < 0) { tip.hidden = true; return; }
                tip.replaceChildren();
                const h = document.createElement('b');
                h.textContent = c.title;
                tip.append(h);
                c.rows.forEach((r) => {
                    const row = document.createElement('div');
                    if (r.color) {
                        const k = document.createElement('i');
                        k.style.background = r.color;
                        row.append(k);
                    }
                    const l = document.createElement('span');
                    l.textContent = r.label;
                    const v = document.createElement('em');
                    v.textContent = r.value;
                    row.append(l, v);
                    tip.append(row);
                });
                tip.hidden = false;
                const w = u.over.clientWidth;
                const tw = tip.offsetWidth;
                const x = left + 14 + tw > w ? left - 14 - tw : left + 14;
                const y = Math.max(0, Math.min((top ?? 0) - tip.offsetHeight / 2, u.over.clientHeight - tip.offsetHeight));
                tip.style.transform = `translate(${Math.round(x)}px, ${Math.round(y)}px)`;
            },
        },
    };
}

/** Opsi dasar: tanpa legenda bawaan, kursor garis tegak saja, tanpa zoom geser. */
export const base = (width, height) => ({
    width, height,
    legend: { show: false },
    cursor: { y: false, drag: { x: false, y: false }, points: { size: 7, width: 2 } },
    padding: [8, 8, 0, 0],
});

/** Seri garis tanpa titik. */
export const line = (label, stroke, extra = {}) => ({ label, stroke, width: 2, points: { show: false }, ...extra });

/** Kanvas tidak dibacakan pembaca layar: nilai terbaca dari angka di kartu dan tooltip. */
export const quiet = (plot) => plot.root.querySelectorAll('canvas').forEach((c) => c.setAttribute('aria-hidden', 'true'));

/** Laju bit, gaya Indonesia (koma desimal). */
export const bps = (v) => {
    if (v == null || Number.isNaN(v)) return 'tidak ada';
    const a = Math.abs(v);
    const u = [['Gbps', 1e9], ['Mbps', 1e6], ['Kbps', 1e3]].find(([, d]) => a >= d);
    return (u ? `${(a / u[1]).toFixed(a / u[1] >= 100 ? 0 : 1)} ${u[0]}` : `${Math.round(a)} bps`).replace('.', ',');
};
const bpsAxis = (v) => {
    const a = Math.abs(v);
    if (a === 0) return '0';
    const u = [['G', 1e9], ['M', 1e6], ['K', 1e3]].find(([, d]) => a >= d);
    return u ? `${String(+(a / u[1]).toFixed(1)).replace('.', ',')} ${u[0]}` : String(Math.round(a));
};

/** Garis nol tegas di tengah grafik cermin. */
const zeroLine = () => ({
    hooks: {
        draw: (u) => {
            const y = Math.round(u.valToPos(0, 'y', true)) + 0.5;
            const { ctx } = u;
            ctx.save();
            ctx.strokeStyle = alpha(color('ink') || '#222222', 0.55);
            ctx.lineWidth = 1;
            ctx.beginPath();
            ctx.moveTo(u.bbox.left, y);
            ctx.lineTo(u.bbox.left + u.bbox.width, y);
            ctx.stroke();
            ctx.restore();
        },
    },
});

/**
 * Grafik cermin trafik: masuk di atas garis nol, keluar di bawah, skala simetris.
 * @param {HTMLElement} el
 * @param {number[]} t unix detik
 * @param {(number|null)[]} ins
 * @param {(number|null)[]} outs
 * @param {{height?:number, compact?:boolean, withSec?:boolean, smooth?:boolean, uPlot:any}} o
 */
export function mirror(el, t, ins, outs, o) {
    const { uPlot } = o;
    const cin = color('series-in');
    const cout = color('series-out');
    const neg = outs.map((v) => (v == null ? null : -v));
    const paths = o.smooth ? uPlot.paths.spline() : undefined;
    const compact = !!o.compact;
    const area = (c) => ({ stroke: c, width: compact ? 1.25 : 1.75, fill: alpha(c, compact ? 0.45 : 0.3), fillTo: 0, points: { show: false }, paths });
    const plot = new uPlot({
        ...base(el.clientWidth, o.height || 240),
        padding: compact ? [4, 4, 0, 0] : [8, 8, 0, 0],
        scales: {
            x: { time: true },
            y: { range: (u) => { let m = 1000; u.data[1].forEach((v) => { if (v > m) m = v; }); u.data[2].forEach((v) => { if (v != null && -v > m) m = -v; }); m *= 1.1; return [-m, m]; } },
        },
        axes: [
            axis({ values: timeTicks(o.withSec), space: compact ? 60 : 80, size: compact ? 26 : 34, font: `${compact ? 11 : 12}px ${css('--font-body') || 'sans-serif'}` }),
            axis({ values: (u, vals) => vals.map(bpsAxis), size: compact ? 44 : 60, space: compact ? 24 : 34, font: `${compact ? 11 : 12}px ${css('--font-body') || 'sans-serif'}` }),
        ],
        series: [{}, { label: 'Masuk', ...area(cin) }, { label: 'Keluar', ...area(cout) }],
        plugins: [zeroLine(), tooltip((u, i) => ({
            title: o.withSec ? fmtTime(u.data[0][i], true) : fmtDateTime(u.data[0][i]),
            rows: [{ label: 'Masuk', value: bps(u.data[1][i]), color: cin }, { label: 'Keluar', value: bps(u.data[2][i]), color: cout }],
        }))],
    }, [t, ins, neg], el);
    quiet(plot);
    return plot;
}
