/*
 * Chart containers (<x-chart>). Loaded only on pages that contain a chart. Colours come from the CSS
 * design tokens (--pmm-chart-1 … 8); amounts in tooltips are formatted as INR. Charts present figures
 * computed by the server — they never calculate financial values.
 */
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', minimumFractionDigits: 2 });

export function palette() {
    return Array.from({ length: 8 }, (_, i) => token(`--pmm-chart-${i + 1}`));
}

export function initCharts(root) {
    Chart.defaults.font.family = token('--pmm-font-family');
    Chart.defaults.color = token('--pmm-text-muted');
    Chart.defaults.borderColor = token('--pmm-chart-grid');

    root.querySelectorAll('[data-chart]').forEach((container) => {
        const canvas = container.querySelector('canvas');
        const source = container.querySelector('script[type="application/json"]');
        if (!canvas || !source || Chart.getChart(canvas)) {
            return;
        }
        const config = JSON.parse(source.textContent);
        const colours = palette();
        config.data.datasets.forEach((dataset, index) => {
            const colour = colours[index % colours.length];
            dataset.backgroundColor ??= config.type === 'doughnut' || config.type === 'pie' ? colours : colour;
            dataset.borderColor ??= config.type === 'line' ? colour : token('--pmm-surface');
        });
        const money = container.dataset.chartFormat !== 'number';
        new Chart(canvas, {
            ...config,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => `${ctx.dataset.label ?? ctx.label}: ${money ? inr.format(ctx.parsed.y ?? ctx.parsed) : ctx.formattedValue}`,
                        },
                    },
                },
                ...(config.options ?? {}),
            },
        });
    });
}
