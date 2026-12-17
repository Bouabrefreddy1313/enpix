/**
 * Graphiques du tableau de bord — Alpine.data('chart', { type, labels, datasets }).
 * Chart.js est chargé à la demande (uniquement sur le tableau de bord).
 *
 * Types : 'line' (visites), 'doughnut' (sources), 'bar' (appareils, heures de pointe).
 */
const BLUES = ['#1E5EFF', '#0B1F44', '#5B8BFF', '#93B4FF', '#38BDF8', '#C7D7FF'];

const loadChart = () => import('chart.js/auto').then((m) => m.default);

function hexToRgba(hex, alpha) {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${alpha})`;
}

function buildConfig({ type, labels, datasets, horizontal = false }, reduced) {
    const fmt = new Intl.NumberFormat('fr-FR');

    const base = {
        responsive: true,
        maintainAspectRatio: false,
        animation: reduced ? false : { duration: 900, easing: 'easeOutQuart' },
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                display: type !== 'bar' || datasets.length > 1,
                position: type === 'doughnut' ? 'bottom' : 'top',
                align: type === 'doughnut' ? 'center' : 'end',
                labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, padding: 16 },
            },
            tooltip: {
                backgroundColor: '#0B1F44',
                padding: 10,
                cornerRadius: 10,
                titleFont: { weight: '600' },
                callbacks: { label: (ctx) => ` ${ctx.dataset.label ?? ctx.label} : ${fmt.format(ctx.parsed.y ?? ctx.parsed.x ?? ctx.parsed)}` },
            },
        },
    };

    if (type === 'doughnut') {
        return {
            type,
            data: {
                labels,
                datasets: [{ data: datasets[0].data, backgroundColor: BLUES, borderColor: '#fff', borderWidth: 3, hoverOffset: 6, borderRadius: 6 }],
            },
            options: {
                ...base,
                cutout: '68%',
                interaction: { mode: 'nearest', intersect: true },
                plugins: { ...base.plugins, tooltip: { ...base.plugins.tooltip, callbacks: { label: (ctx) => ` ${ctx.label} : ${fmt.format(ctx.parsed)}` } } },
            },
        };
    }

    const scales = {
        x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkip: true, autoSkipPadding: 12 } },
        y: { beginAtZero: true, grid: { color: '#EEF2F7' }, border: { display: false }, ticks: { precision: 0, callback: (v) => fmt.format(v) } },
    };

    return {
        type,
        data: {
            labels,
            datasets: datasets.map((ds, i) => {
                const color = BLUES[i % BLUES.length];
                return type === 'line'
                    ? {
                          ...ds,
                          borderColor: color,
                          backgroundColor: (ctx) => {
                              const { chart } = ctx;
                              if (!chart.chartArea) return hexToRgba(color, 0.1);
                              const g = chart.ctx.createLinearGradient(0, chart.chartArea.top, 0, chart.chartArea.bottom);
                              g.addColorStop(0, hexToRgba(color, i === 0 ? 0.28 : 0.12));
                              g.addColorStop(1, hexToRgba(color, 0));
                              return g;
                          },
                          fill: true,
                          tension: 0.38,
                          borderWidth: 2.5,
                          pointRadius: 0,
                          pointHoverRadius: 5,
                          pointBackgroundColor: color,
                      }
                    : {
                          ...ds,
                          backgroundColor: ds.colors ?? (horizontal ? BLUES : color),
                          borderRadius: 8,
                          borderSkipped: false,
                          maxBarThickness: 36,
                      };
            }),
        },
        options: {
            ...base,
            indexAxis: horizontal ? 'y' : 'x',
            scales: horizontal ? { x: scales.y, y: { ...scales.x, ticks: {} } } : scales,
        },
    };
}

export default function chart(config) {
    let instance = null;

    return {
        async init() {
            const Chart = await loadChart();
            if (!this.$refs.canvas?.isConnected) return;

            Chart.defaults.font.family = "'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif";
            Chart.defaults.font.size = 12;
            Chart.defaults.color = '#64748B';

            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            instance = new Chart(this.$refs.canvas, buildConfig(config, reduced));
        },

        destroy() {
            instance?.destroy();
            instance = null;
        },
    };
}
