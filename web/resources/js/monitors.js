// Halaman Cek layanan: grafik waktu respons cek terpilih, dan muat ulang tiap menit selama tab terlihat.
import uPlot from 'uplot';
import * as ck from './chartkit.js';

const ms = (v) => (v == null ? 'tidak ada' : `${v < 10 ? v.toFixed(1) : Math.round(v)} ms`.replace('.', ','));

export function initMonitors() {
    const el = document.querySelector('[data-mon-chart]');
    let plot = null;
    const draw = () => {
        if (!el) return;
        plot?.destroy();
        el.replaceChildren();
        const d = JSON.parse(el.dataset.series || '{}');
        const vals = d.series?.ms || [];
        if (!vals.some((v) => v != null)) {
            const e = document.createElement('div');
            e.className = 'empty';
            e.textContent = 'Belum ada data waktu respons 24 jam terakhir.';
            el.append(e);
            return;
        }
        const c = ck.color('accent');
        const slow = Number(el.dataset.slow) || null;
        plot = new uPlot({
            ...ck.base(el.clientWidth, 200),
            scales: { x: { time: true }, y: { range: (u, min, max) => [0, Math.max((max || 1) * 1.2, slow ? slow * 1.1 : 1)] } },
            axes: [ck.axis({ values: ck.timeTicks(), space: 70 }), ck.axis({ values: (u, v) => v.map((x) => `${x} ms`), size: 64 })],
            series: [{}, ck.line('Waktu respons', c, { fill: ck.gradient(c, 0.22), spanGaps: false })],
            plugins: [ck.tooltip((u, i) => ({ title: ck.fmtDateTime(u.data[0][i]), rows: [{ label: 'Waktu respons', value: ms(u.data[1][i]), color: c }] })),
                ...(slow ? [{ hooks: { draw: (u) => { // garis ambang lambat
                    const y = Math.round(u.valToPos(slow, 'y', true)) + 0.5;
                    const { ctx } = u; ctx.save(); ctx.strokeStyle = ck.color('warn'); ctx.setLineDash([5, 4]); ctx.lineWidth = 1;
                    ctx.beginPath(); ctx.moveTo(u.bbox.left, y); ctx.lineTo(u.bbox.left + u.bbox.width, y); ctx.stroke(); ctx.restore();
                } } }] : [])],
        }, [d.t || [], vals], el);
        ck.quiet(plot);
    };
    draw();
    let rz;
    window.addEventListener('resize', () => { clearTimeout(rz); rz = setTimeout(draw, 150); });
    window.addEventListener('ant-theme', draw);
    // Muat ulang tiap menit, kecuali sedang mengetik di kotak cari atau tab tersembunyi
    setInterval(() => {
        if (document.hidden || document.activeElement?.matches('input, select, textarea')) return;
        location.reload();
    }, 60000);
}
