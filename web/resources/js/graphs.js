// Halaman Grafik trafik: satu permintaan data untuk semua kartu di halaman, lalu grafik cermin per kartu.
import uPlot from 'uplot';
import * as ck from './chartkit.js';

export function initGraphs() {
    const grid = document.querySelector('[data-graphs]');
    if (!grid) return;
    const cards = [...grid.querySelectorAll('[data-graph]')];
    let data = null;
    const plots = new Map();

    const now = (box, ins, outs) => {
        const last = (a) => { for (let i = (a?.length ?? 0) - 1; i >= 0; i--) if (a[i] != null) return a[i]; return null; };
        box.replaceChildren();
        [['Masuk', last(ins), 'series-in'], ['Keluar', last(outs), 'series-out']].forEach(([l, v, k]) => {
            const s = document.createElement('span');
            const i = document.createElement('i');
            i.style.setProperty('--k', `var(--color-${k})`);
            s.append(i, document.createTextNode(`${l} ${ck.bps(v)}`));
            box.append(s);
        });
    };

    const draw = () => {
        plots.forEach((p) => p.destroy());
        plots.clear();
        cards.forEach((card) => {
            const el = card.querySelector('[data-graph-plot]');
            const d = data?.devices?.[card.dataset.graph];
            el.replaceChildren();
            if (!d || (!d.in && !d.out)) {
                card.querySelector('[data-graph-now]').textContent = '';
                const e = document.createElement('div');
                e.className = 'empty';
                e.textContent = 'Belum ada data trafik untuk rentang ini.';
                el.append(e);
                return;
            }
            const empty = data.t.map(() => null);
            const ins = d.in || empty;
            const outs = d.out || empty;
            now(card.querySelector('[data-graph-now]'), ins, outs);
            plots.set(card, ck.mirror(el, data.t, ins, outs, { uPlot, height: 150, compact: true }));
        });
    };

    const load = async () => {
        const u = new URL(grid.dataset.url, location.origin);
        u.searchParams.set('ids', cards.map((c) => c.dataset.graph).join(','));
        try {
            const r = await fetch(u, { headers: { Accept: 'application/json' } });
            if (r.ok) { data = await r.json(); draw(); }
        } catch {
            cards.forEach((c) => { c.querySelector('[data-graph-now]').textContent = 'Gagal memuat data.'; });
        }
    };

    let rz;
    window.addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(() => data && draw(), 200); });
    window.addEventListener('ant-theme', () => data && draw());
    load();
    setInterval(() => { if (!document.hidden) load(); }, 5 * 60 * 1000);
}
