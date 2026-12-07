/**
 * Declarative Chart.js setup.
 *
 * Any <canvas data-chart='{"type":"bar","data":{...},"options":{...}}'>
 * (rendered by the <x-chart> Blade component) is initialised here.
 * Chart.js is loaded lazily so pages without charts do not download it.
 */
import { formatPeso } from '../utils/format';

const palette = ['#0d6efd', '#00a8f3', '#10b981', '#f59e0b', '#ef4444', '#6366f1'];

export async function initCharts(root = document) {
  const canvases = root.querySelectorAll('canvas[data-chart]');
  if (!canvases.length) return;

  const { Chart, registerables } = await import('chart.js');
  Chart.register(...registerables);
  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = '#64748b';
  Chart.defaults.plugins.legend.labels.boxWidth = 12;

  canvases.forEach((canvas) => {
    const config = JSON.parse(canvas.dataset.chart);
    const currency = canvas.dataset.currency === 'true';

    config.data.datasets.forEach((dataset, i) => {
      const multi = ['doughnut', 'pie'].includes(config.type);
      dataset.backgroundColor ??= multi ? palette : palette[i % palette.length];
      dataset.borderColor ??= multi ? '#fff' : palette[i % palette.length];
      dataset.borderRadius ??= config.type === 'bar' ? 6 : 0;
      dataset.tension ??= 0.35;
    });

    config.options = {
      responsive: true,
      maintainAspectRatio: false,
      ...config.options,
    };

    if (currency) {
      config.options.plugins ??= {};
      config.options.plugins.tooltip = {
        callbacks: { label: (ctx) => ` ${formatPeso(ctx.parsed.y ?? ctx.parsed)}` },
      };
      if (!['doughnut', 'pie'].includes(config.type)) {
        config.options.scales = {
          y: { beginAtZero: true, ticks: { callback: (v) => formatPeso(v, 0) } },
          x: { grid: { display: false } },
        };
      }
    }

    new Chart(canvas, config);
  });
}
