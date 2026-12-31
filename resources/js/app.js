import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

Alpine.start();

for (const canvas of document.querySelectorAll('[data-chart]')) {
    const series = JSON.parse(canvas.dataset.chart);
    new Chart(canvas, {
        type: 'line',
        data: {
            labels: series.labels,
            datasets: [
                { label: 'CPU', data: series.cpu, borderColor: '#0f766e' },
                { label: 'RAM', data: series.ram, borderColor: '#4f46e5' },
                { label: 'Disk (/)', data: series.disk, borderColor: '#b45309' },
                ...Object.entries(series.mounts ?? {}).map(([mount, data], index) => ({
                    label: 'Disk (' + mount + ')',
                    data,
                    borderColor: 'hsl(' + ((index * 137 + 330) % 360) + ' 65% 40%)',
                })),
            ],
        },
        options: {
            maintainAspectRatio: false,
            interaction: { intersect: false, mode: 'index' },
            elements: { point: { radius: 0 }, line: { borderWidth: 2 } },
            scales: { y: { min: 0, max: 100 }, x: { ticks: { maxTicksLimit: 7 } } },
            plugins: { legend: { labels: { usePointStyle: true, pointStyle: 'line' } } },
        },
    });
}
