<?php

/*
| Sidebar navigation (approved Phase 2 structure). An item is shown only when its named route exists and
| the signed-in user holds its permission key, so modules appear as their phases ship. 'admin_only' items
| are reserved to the Super Admin. Hiding an item is never the access control: every route checks again.
*/

return [

    'personal' => [
        ['label' => 'Overview', 'items' => [
            ['label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'route' => 'workspace.dashboard', 'permission' => 'dashboard.view'],
            ['label' => 'Financial calendar', 'icon' => 'bi-calendar3', 'route' => 'workspace.calendar', 'permission' => 'calendar.view'],
        ]],
        ['label' => 'Money', 'items' => [
            ['label' => 'Transactions', 'icon' => 'bi-arrow-left-right', 'route' => 'workspace.transactions.index', 'permission' => 'transactions.view'],
            ['label' => 'Accounts', 'icon' => 'bi-bank', 'route' => 'workspace.accounts.index', 'permission' => 'accounts.view'],
            ['label' => 'Cards', 'icon' => 'bi-credit-card', 'route' => 'workspace.cards.index', 'permission' => 'cards.view'],
            ['label' => 'Payees and payers', 'icon' => 'bi-person-lines-fill', 'route' => 'workspace.contacts.index', 'permission' => 'contacts.view'],
            ['label' => 'Categories and tags', 'icon' => 'bi-tags', 'route' => 'workspace.categories.index', 'permission' => 'categories.view'],
            ['label' => 'Recurring', 'icon' => 'bi-arrow-repeat', 'route' => 'workspace.recurring.index', 'permission' => 'recurring.view'],
        ]],
        ['label' => 'Planning', 'items' => [
            ['label' => 'Budgets', 'icon' => 'bi-pie-chart', 'route' => 'workspace.budgets.index', 'permission' => 'budgets.view'],
            ['label' => 'Financial goals', 'icon' => 'bi-trophy', 'route' => 'workspace.goals.index', 'permission' => 'goals.view'],
            ['label' => 'Net worth', 'icon' => 'bi-graph-up-arrow', 'route' => 'workspace.net-worth', 'permission' => 'net_worth.view'],
        ]],
        ['label' => 'Obligations', 'items' => [
            ['label' => 'Lending and borrowing', 'icon' => 'bi-people', 'route' => 'workspace.loans.index', 'permission' => 'loans.view'],
            ['label' => 'EMI', 'icon' => 'bi-cash-stack', 'route' => 'workspace.emi.index', 'permission' => 'emi.view'],
            ['label' => 'Subscriptions', 'icon' => 'bi-collection-play', 'route' => 'workspace.subscriptions.index', 'permission' => 'subscriptions.view'],
            ['label' => 'Payment reminders', 'icon' => 'bi-bell', 'route' => 'workspace.reminders.index', 'permission' => 'reminders.view'],
        ]],
        ['label' => 'Insights', 'items' => [
            ['label' => 'Financial snapshots', 'icon' => 'bi-camera', 'route' => 'workspace.snapshots.index', 'permission' => 'snapshots.view'],
            ['label' => 'Smart reports', 'icon' => 'bi-file-earmark-bar-graph', 'route' => 'workspace.reports', 'permission' => 'reports.view'],
            ['label' => 'Expense analytics', 'icon' => 'bi-bar-chart-line', 'route' => 'workspace.analytics', 'permission' => 'analytics.view'],
            ['label' => 'Month-to-month', 'icon' => 'bi-layout-split', 'route' => 'workspace.month-comparison', 'permission' => 'month_comparison.view'],
            ['label' => 'Annual review', 'icon' => 'bi-calendar2-range', 'route' => 'workspace.annual-review', 'permission' => 'annual_review.view'],
            ['label' => 'What If simulator', 'icon' => 'bi-sliders', 'route' => 'workspace.simulator.index', 'permission' => 'simulator.view'],
        ]],
        ['label' => 'Records', 'items' => [
            ['label' => 'Reconciliation', 'icon' => 'bi-check2-square', 'route' => 'workspace.reconciliations.index', 'permission' => 'reconciliation.view'],
            ['label' => 'Notes', 'icon' => 'bi-journal-text', 'route' => 'workspace.notes.index', 'permission' => 'notes.view'],
            ['label' => 'Documents', 'icon' => 'bi-paperclip', 'route' => 'workspace.documents.index', 'permission' => 'documents.view'],
            ['label' => 'Recycle Bin', 'icon' => 'bi-trash3', 'route' => 'workspace.recycle-bin', 'permission' => 'recycle_bin.view'],
        ]],
        ['label' => 'Support', 'items' => [
            ['label' => 'Help & Guides', 'icon' => 'bi-question-circle', 'route' => 'help.index', 'permission' => 'help.view'],
        ]],
    ],

    'admin' => [
        ['label' => 'Administration', 'items' => [
            ['label' => 'Admin dashboard', 'icon' => 'bi-speedometer2', 'route' => 'admin.dashboard', 'permission' => null],
        ]],
        ['label' => 'People', 'items' => [
            ['label' => 'Regular Users', 'icon' => 'bi-people', 'route' => 'admin.users.index', 'permission' => 'admin.users.view'],
            ['label' => 'Admin accounts', 'icon' => 'bi-person-badge', 'route' => 'admin.admins.index', 'permission' => 'admin.admins.view'],
            ['label' => 'Roles and permissions', 'icon' => 'bi-shield-lock', 'route' => 'admin.roles.index', 'permission' => 'admin.roles.view'],
        ]],
        ['label' => 'System', 'items' => [
            ['label' => 'Application settings', 'icon' => 'bi-gear', 'route' => 'admin.settings.edit', 'permission' => 'admin.settings.view'],
            ['label' => 'Payment methods', 'icon' => 'bi-wallet2', 'route' => 'admin.payment-methods.index', 'permission' => 'admin.payment_methods.manage'],
        ]],
        ['label' => 'Logs', 'items' => [
            ['label' => 'Login history', 'icon' => 'bi-box-arrow-in-right', 'route' => 'admin.login-history', 'permission' => 'admin.login_history.view'],
            ['label' => 'Activity logs', 'icon' => 'bi-activity', 'route' => 'admin.activity', 'permission' => 'admin.activity.view'],
            ['label' => 'Audit logs', 'icon' => 'bi-journal-check', 'route' => 'admin.audit', 'permission' => 'admin.audit.view'],
        ]],
        ['label' => 'Content', 'items' => [
            ['label' => 'Help articles', 'icon' => 'bi-book', 'route' => 'admin.help.index', 'permission' => 'admin.help.view_all'],
        ]],
    ],

    // Account menu (self-service, always permitted for an active account).
    'account' => [
        ['label' => 'My profile', 'icon' => 'bi-person', 'route' => 'settings.profile'],
        ['label' => 'Preferences', 'icon' => 'bi-sliders2', 'route' => 'settings.preferences'],
        ['label' => 'Password and security', 'icon' => 'bi-shield-lock', 'route' => 'settings.security'],
        ['label' => 'My activity log', 'icon' => 'bi-activity', 'route' => 'settings.activity'],
        ['label' => 'Help & Guides', 'icon' => 'bi-question-circle', 'route' => 'help.index'],
    ],

];
