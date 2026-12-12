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
