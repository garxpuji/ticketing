import {
    Chart, DoughnutController, ArcElement, BarController, BarElement,
    CategoryScale, LinearScale, Legend, Tooltip,
} from 'chart.js';

Chart.register(DoughnutController, ArcElement, BarController, BarElement, CategoryScale, LinearScale, Legend, Tooltip);
Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
const intro = () => reducedMotion.matches ? false : { duration: 400, easing: 'easeOutCubic' };
Chart.defaults.maintainAspectRatio = false;

const volume = document.getElementById('ticketVolumesChart');
const trend = document.getElementById('ticketTrendChart');
const counts = ['pending', 'process', 'close'].map(key => Number(volume.dataset[key]));
const total = counts.reduce((sum, value) => sum + value, 0);
const tokens = getComputedStyle(document.documentElement);
const color = key => tokens.getPropertyValue('--gn-' + key).trim();

volume.parentElement.hidden = false;
const donut = new Chart(volume, {
    type: 'doughnut',
    data: {
        labels: total ? ['Pending', 'Dalam Proses', 'Selesai'] : ['Belum Ada Tiket'],
        datasets: [{
            data: total ? counts : [1],
            backgroundColor: total ? ['#0284c7', '#d97706', '#15803d'] : ['#64748b'],
            borderColor: () => color('surface'),
            borderWidth: 2,
        }],
    },
    options: {
        cutout: '68%',
        animation: intro(),
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label({ label, raw }) {
                        if (!total) return 'Belum ada data tiket';
                        return `${label}: ${raw} tiket (${(raw / total * 100).toFixed(1)}%)`;
                    },
                },
            },
        },
    },
});

trend.parentElement.hidden = false;
const bars = new Chart(trend, {
    type: 'bar',
    data: {
        labels: JSON.parse(trend.dataset.labels),
        datasets: [
            { label: 'Tiket Masuk', data: JSON.parse(trend.dataset.created), backgroundColor: () => color('chart-in'), borderRadius: 4 },
            { label: 'Tiket Selesai', data: JSON.parse(trend.dataset.closed), backgroundColor: () => color('chart-out'), borderRadius: 4 },
        ],
    },
    options: {
        animation: intro(),
        scales: {
            x: { grid: { display: false }, ticks: { color: color('muted'), font: { size: 11 } } },
            y: {
                beginAtZero: true,
                grid: { color: color('line') },
                ticks: { color: color('muted'), precision: 0, font: { size: 11 } },
            },
        },
        plugins: {
            legend: {
                align: 'end',
                labels: { boxWidth: 12, boxHeight: 12, color: color('muted'), font: { size: 11, weight: '600' } },
            },
            tooltip: { callbacks: { label: ctx => `${ctx.dataset.label}: ${ctx.raw} tiket` } },
        },
    },
});
const trendSummary = document.getElementById('trendSummary');
trendSummary.classList.remove('w-full', 'mt-4');
trendSummary.classList.add('sr-only');

function finishIntro() {
    for (const chart of [donut, bars]) {
        chart.stop();
        chart.options.animation = false;
        chart.update('none');
    }
}

reducedMotion.addEventListener('change', event => {
    if (event.matches) finishIntro();
});

window.addEventListener('gayuhnet:theme', () => {
    bars.options.scales.x.ticks.color = color('muted');
    bars.options.scales.y.ticks.color = color('muted');
    bars.options.scales.y.grid.color = color('line');
    bars.options.plugins.legend.labels.color = color('muted');
    finishIntro();
});
