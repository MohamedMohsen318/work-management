import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

/**
 * Declarative charts: <canvas data-chart='{"type":"line","data":{...},"options":{...}}'></canvas>
 * The JSON comes from the controller/view, so no inline <script> is needed (CSP friendly).
 */
function boot() {
    document.querySelectorAll('canvas[data-chart]').forEach((el) => {
        if (el.dataset.ready) return;

        const config = JSON.parse(el.dataset.chart);
        config.options = { maintainAspectRatio: false, ...(config.options || {}) };
        new Chart(el, config);
        el.dataset.ready = '1';
    });
}

document.addEventListener('DOMContentLoaded', boot);
