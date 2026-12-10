<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart === 'undefined') return;

    const PURPLE = '#8b5cf6', PURPLE_DARK = '#7c3aed';
    Chart.defaults.font.family = 'Poppins, sans-serif';
    Chart.defaults.color = '#6b7280';

    const monthlyLabels = @json($monthlyGyms->pluck('label')->values());
    const monthlyValues = @json($monthlyGyms->pluck('count')->map(fn($v) => (int) $v)->values());
    const dailyLabels   = @json($dailyGyms->pluck('label')->values());
    const dailyValues   = @json($dailyGyms->pluck('count')->map(fn($v) => (int) $v)->values());

    // Shared tooltip look
    const tooltipStyle = {
        backgroundColor: '#111827',
        titleColor: '#fff',
        bodyColor: '#e5e7eb',
        titleFont: { weight: '700', size: 12 },
        bodyFont: { size: 12 },
        padding: 10,
        cornerRadius: 10,
        displayColors: false,
        caretSize: 6,
    };

    // ----------------------------------------------------------------------
    // Value labels above points (small plugin so we don't need an extra CDN)
    // ----------------------------------------------------------------------
    const pointLabels = {
        id: 'pointLabels',
        afterDatasetsDraw(chart, _args, opts) {
            if (!opts.enabled) return;
            const { ctx } = chart;
            const meta = chart.getDatasetMeta(0);
            ctx.save();
            ctx.font = '800 11px "Space Grotesk", sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'bottom';
            meta.data.forEach((pt, i) => {
                const v = chart.data.datasets[0].data[i];
                if (!v) return;
                const text = String(v);
                const w = ctx.measureText(text).width + 10, h = 18;
                const x = pt.x, y = pt.y - 12;
                ctx.fillStyle = '#111827';
                ctx.beginPath();
                ctx.roundRect(x - w / 2, y - h, w, h, 6);
                ctx.fill();
                ctx.fillStyle = '#fff';
                ctx.fillText(text, x, y - 3);
            });
            ctx.restore();
        }
    };

    // ----------------------------------------------------------------------
    // New Gyms Onboarded — smooth area line
    // ----------------------------------------------------------------------
    const lineEl = document.getElementById('gymsOnboardChart');
    let lineChart = null;
    if (lineEl) {
        const ctx = lineEl.getContext('2d');
        const gradient = ctx.createLinearGradient(0, 0, 0, 330);
        gradient.addColorStop(0, 'rgba(139, 92, 246, 0.35)');
        gradient.addColorStop(1, 'rgba(139, 92, 246, 0.02)');

        lineChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: monthlyLabels,
                datasets: [{
                    label: 'New Gyms',
                    data: monthlyValues,
                    borderColor: PURPLE_DARK,
                    borderWidth: 3,
                    backgroundColor: gradient,
                    fill: true,
                    tension: 0.45,            // smooth bezier curve
                    cubicInterpolationMode: 'monotone',
                    pointRadius: 4,
                    pointHoverRadius: 7,
                    pointBackgroundColor: PURPLE,
                    pointBorderColor: '#fff',
                    pointBorderWidth: 2.5,
                    pointHoverBorderWidth: 3,
                }]
            },
            plugins: [pointLabels],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 900, easing: 'easeOutQuart' },
                animations: { y: { from: 330 } },
                interaction: { mode: 'index', intersect: false },
                layout: { padding: { top: 24, right: 12, left: 4 } },
                plugins: {
                    legend: { display: false },
                    pointLabels: { enabled: true },
                    tooltip: {
                        ...tooltipStyle,
                        callbacks: {
                            label: c => ' ' + c.parsed.y + (c.parsed.y === 1 ? ' gym onboarded' : ' gyms onboarded'),
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        border: { display: false },
                        ticks: { font: { size: 11, weight: '600' }, maxRotation: 0, autoSkip: true, maxTicksLimit: 12 },
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#eef2f7', borderDash: [5, 5] },
                        border: { display: false, dash: [5, 5] },
                        ticks: { precision: 0, font: { size: 11, weight: '600' }, padding: 8 },
                    }
                }
            }
        });

        document.querySelectorAll('[data-chart-range]').forEach(btn => {
            btn.addEventListener('click', function () {
                document.querySelectorAll('[data-chart-range]').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                const isDaily = this.dataset.chartRange === 'daily';
                lineChart.data.labels = isDaily ? dailyLabels : monthlyLabels;
                lineChart.data.datasets[0].data = isDaily ? dailyValues : monthlyValues;
                lineChart.options.plugins.pointLabels.enabled = !isDaily || dailyValues.filter(v => v > 0).length <= 12;
                lineChart.update('active');
            });
        });
    }

    // ----------------------------------------------------------------------
    // Acquisition sources — doughnut with center total
    // ----------------------------------------------------------------------
    const acquisitionLabels = @json($acquisitionLabels);
    const acquisitionValues = @json($acquisitionValues);
    const donutEl = document.getElementById('acquisitionChart');
    const donutWrap = document.getElementById('acquisitionChartWrap');

    if (donutEl && !acquisitionValues.length) {
        donutWrap.innerHTML = '<div class="text-muted text-center pt-5">No acquisition data yet.</div>';
    } else if (donutEl) {
        const total = acquisitionValues.reduce((a, b) => a + b, 0);
        const centerText = {
            id: 'centerText',
            afterDraw(chart) {
                const { ctx, chartArea: { left, right, top, bottom } } = chart;
                const x = (left + right) / 2, y = (top + bottom) / 2;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.font = '800 26px "Space Grotesk", sans-serif';
                ctx.fillStyle = '#111827';
                ctx.fillText(total, x, y - 8);
                ctx.font = '600 11px Poppins, sans-serif';
                ctx.fillStyle = '#6b7280';
                ctx.fillText('GYMS', x, y + 14);
                ctx.restore();
            }
        };
        new Chart(donutEl, {
            type: 'doughnut',
            data: {
                labels: acquisitionLabels,
                datasets: [{
                    data: acquisitionValues,
                    backgroundColor: ['#7c3aed', '#ff6b2c', '#16c784', '#3b9eff', '#ffb020', '#ec4899', '#06b6d4', '#64748b'],
                    borderColor: '#fff',
                    borderWidth: 3,
                    hoverOffset: 10,
                    borderRadius: 6,
                    spacing: 2,
                }]
            },
            plugins: [centerText],
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '68%',
                animation: { animateRotate: true, animateScale: true, duration: 900, easing: 'easeOutQuart' },
                layout: { padding: 6 },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, pointStyle: 'circle', boxWidth: 8, padding: 14, font: { size: 12 } }
                    },
                    tooltip: {
                        ...tooltipStyle,
                        callbacks: {
                            label: c => {
                                const v = c.parsed;
                                const pct = total ? Math.round(v / total * 100) : 0;
                                return ' ' + v + (v === 1 ? ' gym' : ' gyms') + ' · ' + pct + '%';
                            }
                        }
                    }
                }
            }
        });
    }
});
</script>
