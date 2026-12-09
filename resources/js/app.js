/*
 * PMM application script (Vite entry). Common behaviour only; each module wires itself through data
 * attributes, so templates never need inline scripts and nothing is added to the global scope.
 * Page-specific features (charts) load on demand.
 */
import 'bootstrap';
import { initSidebar } from './modules/sidebar.js';
import { initForms } from './modules/forms.js';
import { initTables } from './modules/tables.js';
import { initDialogs } from './modules/dialogs.js';
import { initFeedback } from './modules/feedback.js';

function boot() {
    initSidebar(document);
    initForms(document);
    initTables(document);
    initDialogs(document);
    initFeedback(document);

    if (document.querySelector('[data-chart]')) {
        import('./modules/charts.js').then(({ initCharts }) => initCharts(document));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
