<?php

/*
| Sidebar navigation (approved Phase 2 structure). An item is shown only when its named route exists and
| the signed-in user holds its permission key, so modules appear as their phases ship. 'admin_only' items
| are reserved to the Super Admin. Hiding an item is never the access control: every route checks again.
*/

return [

    'personal' => [
        ['label' => 'Overview', 'items' => [
            ['label' => 'Dashboard', 'icon' => 'icon-layout-dashboard', 'route' => 'workspace.dashboard', 'permission' => 'dashboard.view'],
            ['label' => 'Financial calendar', 'icon' => 'icon-calendar', 'route' => 'workspace.calendar', 'permission' => 'calendar.view'],
        ]],
        ['label' => 'Money', 'items' => [
            ['label' => 'Transactions', 'icon' => 'icon-arrow-left-right', 'route' => 'workspace.transactions.index', 'permission' => 'transactions.view'],
            ['label' => 'Accounts', 'icon' => 'icon-landmark', 'route' => 'workspace.accounts.index', 'permission' => 'accounts.view'],
            ['label' => 'Cards', 'icon' => 'icon-credit-card', 'route' => 'workspace.cards.index', 'permission' => 'cards.view'],
            ['label' => 'Payees and payers', 'icon' => 'icon-contact', 'route' => 'workspace.contacts.index', 'permission' => 'contacts.view'],
            ['label' => 'Categories and tags', 'icon' => 'icon-tags', 'route' => 'workspace.categories.index', 'permission' => 'categories.view'],
            ['label' => 'Recurring', 'icon' => 'icon-repeat', 'route' => 'workspace.recurring.index', 'permission' => 'recurring.view'],
        ]],
        ['label' => 'Planning', 'items' => [
            ['label' => 'Budgets', 'icon' => 'icon-chart-pie', 'route' => 'workspace.budgets.index', 'permission' => 'budgets.view'],
            ['label' => 'Financial goals', 'icon' => 'icon-trophy', 'route' => 'workspace.goals.index', 'permission' => 'goals.view'],
            ['label' => 'Net worth', 'icon' => 'icon-trending-up', 'route' => 'workspace.net-worth', 'permission' => 'net_worth.view'],
        ]],
        ['label' => 'Obligations', 'items' => [
            ['label' => 'Lending and borrowing', 'icon' => 'icon-users', 'route' => 'workspace.loans.index', 'permission' => 'loans.view'],
            ['label' => 'EMI', 'icon' => 'icon-hand-coins', 'route' => 'workspace.emi.index', 'permission' => 'emi.view'],
            ['label' => 'Subscriptions', 'icon' => 'icon-tv', 'route' => 'workspace.subscriptions.index', 'permission' => 'subscriptions.view'],
            ['label' => 'Payment reminders', 'icon' => 'icon-bell', 'route' => 'workspace.reminders.index', 'permission' => 'reminders.view'],
        ]],
        ['label' => 'Insights', 'items' => [
            ['label' => 'Financial snapshots', 'icon' => 'icon-camera', 'route' => 'workspace.snapshots.index', 'permission' => 'snapshots.view'],
            ['label' => 'Smart reports', 'icon' => 'icon-file-chart-column', 'route' => 'workspace.reports', 'permission' => 'reports.view'],
            ['label' => 'Expense analytics', 'icon' => 'icon-chart-column', 'route' => 'workspace.analytics', 'permission' => 'analytics.view'],
            ['label' => 'Month-to-month', 'icon' => 'icon-columns-2', 'route' => 'workspace.month-comparison', 'permission' => 'month_comparison.view'],
            ['label' => 'Annual review', 'icon' => 'icon-calendar-range', 'route' => 'workspace.annual-review', 'permission' => 'annual_review.view'],
            ['label' => 'My exports', 'icon' => 'icon-download', 'route' => 'workspace.exports.index', 'permission' => null],
            ['label' => 'What If simulator', 'icon' => 'icon-sliders-horizontal', 'route' => 'workspace.simulator.index', 'permission' => 'simulator.view'],
        ]],
        ['label' => 'Records', 'items' => [
            ['label' => 'Reconciliation', 'icon' => 'icon-square-check', 'route' => 'workspace.reconciliations.index', 'permission' => 'reconciliation.view'],
            ['label' => 'Notes', 'icon' => 'icon-notebook-text', 'route' => 'workspace.notes.index', 'permission' => 'notes.view'],
            ['label' => 'Documents', 'icon' => 'icon-paperclip', 'route' => 'workspace.documents.index', 'permission' => 'documents.view'],
            ['label' => 'Recycle Bin', 'icon' => 'icon-trash-2', 'route' => 'workspace.recycle-bin', 'permission' => 'recycle_bin.view'],
        ]],
        ['label' => 'Support', 'items' => [
            ['label' => 'Help & Guides', 'icon' => 'icon-circle-help', 'route' => 'help.index', 'permission' => 'help.view'],
        ]],
    ],

    'admin' => [
        ['label' => 'Administration', 'items' => [
            ['label' => 'Admin dashboard', 'icon' => 'icon-gauge', 'route' => 'admin.dashboard', 'permission' => null],
        ]],
        ['label' => 'People', 'items' => [
            ['label' => 'Users', 'icon' => 'icon-users', 'route' => 'admin.users.index', 'permission' => 'admin.users.view'],
            ['label' => 'Admin accounts', 'icon' => 'icon-id-card', 'route' => 'admin.admins.index', 'permission' => 'admin.admins.view'],
            ['label' => 'Roles and permissions', 'icon' => 'icon-shield', 'route' => 'admin.roles.index', 'permission' => 'admin.roles.view'],
        ]],
        ['label' => 'System', 'items' => [
            ['label' => 'Application settings', 'icon' => 'icon-settings', 'route' => 'admin.settings.edit', 'permission' => 'admin.settings.view'],
            ['label' => 'Payment methods', 'icon' => 'icon-wallet', 'route' => 'admin.payment-methods.index', 'permission' => 'admin.payment_methods.manage'],
        ]],
        ['label' => 'Logs', 'items' => [
            ['label' => 'Login history', 'icon' => 'icon-log-in', 'route' => 'admin.login-history', 'permission' => 'admin.login_history.view'],
            ['label' => 'Activity logs', 'icon' => 'icon-activity', 'route' => 'admin.activity', 'permission' => 'admin.activity.view'],
            ['label' => 'Audit logs', 'icon' => 'icon-clipboard-check', 'route' => 'admin.audit', 'permission' => 'admin.audit.view'],
        ]],
        ['label' => 'Content', 'items' => [
            ['label' => 'Help articles', 'icon' => 'icon-book-open', 'route' => 'admin.help.index', 'permission' => 'admin.help.view_all'],
        ]],
    ],

    // Account menu (self-service, always permitted for an active account).
    'account' => [
        ['label' => 'My profile', 'icon' => 'icon-user', 'route' => 'settings.profile'],
        ['label' => 'Preferences', 'icon' => 'icon-sliders-vertical', 'route' => 'settings.preferences'],
        ['label' => 'Password and security', 'icon' => 'icon-shield', 'route' => 'settings.security'],
        ['label' => 'My activity log', 'icon' => 'icon-activity', 'route' => 'settings.activity'],
        ['label' => 'Help & Guides', 'icon' => 'icon-circle-help', 'route' => 'help.index'],
    ],

];
