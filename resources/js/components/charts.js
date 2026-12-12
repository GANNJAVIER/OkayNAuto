/**
 * Declarative Chart.js setup.
 *
 * Any <canvas data-chart='{"type":"bar","data":{...},"options":{...}}'>
 * (rendered by the <x-chart> Blade component) is initialised here.
 * Chart.js is loaded lazily so pages without charts do not download it.
 */
import { formatPeso } from '../utils/format';

const palette = ['#0d6efd', '#00a8f3', '#10b981', '#f59e0b', '#ef4444', '#6366f1'];

// A line chart with fill: true gets a soft gradient under the line (fades to clear).
function areaFill(hex) {
  return (ctx) => {
    const { chart } = ctx;
    if (!chart.chartArea) return `${hex}22`;
    const { top, bottom } = chart.chartArea;
    const gradient = chart.ctx.createLinearGradient(0, top, 0, bottom);
    gradient.addColorStop(0, `${hex}40`);
    gradient.addColorStop(1, `${hex}00`);
    return gradient;
  };
}

export async function initCharts(root = document) {
  const canvases = root.querySelectorAll('canvas[data-chart]');
  if (!canvases.length) return;

  const { Chart, registerables } = await import('chart.js');
  Chart.register(...registerables);
  Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
  Chart.defaults.color = '#556171';
  Chart.defaults.borderColor = '#e5e7eb';
  Chart.defaults.plugins.legend.labels.boxWidth = 10;
  Chart.defaults.plugins.legend.labels.usePointStyle = true;
  Chart.defaults.plugins.tooltip.backgroundColor = '#041432';
  Chart.defaults.plugins.tooltip.padding = 10;
  Chart.defaults.plugins.tooltip.cornerRadius = 10;

  canvases.forEach((canvas) => {
    const config = JSON.parse(canvas.dataset.chart);
    const currency = canvas.dataset.currency === 'true';

    config.data.datasets.forEach((dataset, i) => {
      const multi = ['doughnut', 'pie'].includes(config.type);
      const colour = palette[i % palette.length];
      dataset.backgroundColor ??= multi ? palette : (config.type === 'line' && dataset.fill ? areaFill(colour) : colour);
      dataset.borderColor ??= multi ? '#fff' : colour;
      dataset.borderRadius ??= config.type === 'bar' ? 8 : 0;
      dataset.tension ??= 0.4;
      if (config.type === 'line') {
        dataset.borderWidth ??= 3;
        dataset.pointRadius ??= 0;
        dataset.pointHoverRadius ??= 6;
        dataset.pointBackgroundColor ??= colour;
      }
      if (multi) {
        dataset.borderWidth ??= 3;
        dataset.hoverOffset ??= 6;
      }
    });
    if (['doughnut', 'pie'].includes(config.type)) {
      config.options = { cutout: '68%', ...config.options };
    }
    if (config.type === 'line') {
      config.options = { interaction: { mode: 'index', intersect: false }, ...config.options };
    }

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
          y: { beginAtZero: true, border: { display: false }, ticks: { callback: (v) => formatPeso(v, 0) } },
          x: { grid: { display: false }, border: { display: false } },
        };
      }
    }

    new Chart(canvas, config);
  });
}
