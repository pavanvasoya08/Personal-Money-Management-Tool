/*
 * PMM application script (Vite entry). Common behaviour only; each module wires itself through data
 * attributes, so templates never need inline scripts and nothing is added to the global scope.
 * Page-specific features (charts) load on demand.
 */
import 'bootstrap';
import { initSidebar } from './modules/sidebar.js';
import { initForms } from './modules/forms.js';
import { initSelects } from './modules/select.js';
import { initTables } from './modules/tables.js';
import { initDialogs } from './modules/dialogs.js';
import { initFeedback } from './modules/feedback.js';
import { initOtp } from './modules/otp.js';
import { initCheckGroups } from './modules/check-groups.js';
import { initTransactionForm } from './modules/transaction-form.js';
import { initIcons } from './modules/icons.js';
import { initReconciliation } from './modules/reconciliation.js';
import { initPlanning } from './modules/planning.js';
import { initObligations } from './modules/obligations.js';
import { initReports } from './modules/reports.js';
import { initPwa } from './modules/pwa.js';

function boot() {
    document.documentElement.classList.add('js');
    initIcons(document);
    initSidebar(document);
    initSelects(document);
    initForms(document);
    initTables(document);
    initDialogs(document);
    initFeedback(document);
    initOtp(document);
    initCheckGroups(document);
    initTransactionForm(document);
    initReconciliation(document);
    initPlanning(document);
    initObligations(document);
    initReports(document);
    initPwa();

    if (document.querySelector('[data-bin-select-matching], #bin-bulk-restore, #bin-bulk-delete')) {
        import('./modules/recycle-bin.js').then(({ initRecycleBin }) => initRecycleBin(document));
    }
    if (document.querySelector('textarea[data-rich-editor]')) {
        import('./modules/editor.js').then(({ initEditors }) => initEditors(document));
    }
    if (document.querySelector('[data-chart]')) {
        import('./modules/charts.js').then(({ initCharts }) => initCharts(document));
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
