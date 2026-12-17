<?php

/*
| Sidebar navigation (approved Phase 2 structure). An item is shown only when its named route exists and
| the signed-in user holds its permission key, so modules appear as their phases ship. 'admin_only' items
| are reserved to the Super Admin. Hiding an item is never the access control: every route checks again.
*/

return [

    'personal' => [
        // UX-009 (owner-approved product review): everyday money first, bills together, setup last.
        ['label' => 'Overview', 'items' => [
            ['label' => 'Dashboard', 'icon' => 'icon-layout-dashboard', 'route' => 'workspace.dashboard', 'permission' => 'dashboard.view'],
            ['label' => 'Financial calendar', 'icon' => 'icon-calendar', 'route' => 'workspace.calendar', 'permission' => 'calendar.view'],
        ]],
        ['label' => 'Money', 'items' => [
            ['label' => 'Transactions', 'icon' => 'icon-arrow-left-right', 'route' => 'workspace.transactions.index', 'permission' => 'transactions.view'],
            ['label' => 'Accounts', 'icon' => 'icon-landmark', 'route' => 'workspace.accounts.index', 'permission' => 'accounts.view'],
            ['label' => 'Cards', 'icon' => 'icon-credit-card', 'route' => 'workspace.cards.index', 'permission' => 'cards.view'],
            ['label' => 'Reconciliation', 'icon' => 'icon-square-check', 'route' => 'workspace.reconciliations.index', 'permission' => 'reconciliation.view'],
        ]],
        ['label' => 'Bills and repayments', 'items' => [
            ['label' => 'Subscriptions', 'icon' => 'icon-tv', 'route' => 'workspace.subscriptions.index', 'permission' => 'subscriptions.view'],
            ['label' => 'EMI', 'icon' => 'icon-hand-coins', 'route' => 'workspace.emi.index', 'permission' => 'emi.view'],
            ['label' => 'Recurring', 'icon' => 'icon-repeat', 'route' => 'workspace.recurring.index', 'permission' => 'recurring.view'],
            ['label' => 'Lending and borrowing', 'icon' => 'icon-users', 'route' => 'workspace.loans.index', 'permission' => 'loans.view'],
            ['label' => 'Reminders', 'icon' => 'icon-bell', 'route' => 'workspace.reminders.index', 'permission' => 'reminders.view'],
        ]],
        ['label' => 'Planning', 'items' => [
            ['label' => 'Budgets', 'icon' => 'icon-chart-pie', 'route' => 'workspace.budgets.index', 'permission' => 'budgets.view'],
            ['label' => 'Financial goals', 'icon' => 'icon-trophy', 'route' => 'workspace.goals.index', 'permission' => 'goals.view'],
            ['label' => 'Net worth', 'icon' => 'icon-trending-up', 'route' => 'workspace.net-worth', 'permission' => 'net_worth.view'],
            ['label' => 'What If simulator', 'icon' => 'icon-sliders-horizontal', 'route' => 'workspace.simulator.index', 'permission' => 'simulator.view'],
        ]],
        // SIM-001: one "Reports" entry; its pages share a tab strip (workspace.reports._hub). [route, permission, tab label]
        ['label' => 'Reports', 'items' => [
            ['label' => 'Reports', 'icon' => 'icon-file-chart-column', 'route' => 'workspace.reports', 'permission' => null, 'hub' => [
                ['workspace.reports', 'reports.view', 'Smart reports'],
                ['workspace.analytics', 'analytics.view', 'Expense analytics'],
                ['workspace.month-comparison', 'month_comparison.view', 'Month-to-month'],
                ['workspace.annual-review', 'annual_review.view', 'Annual review'],
                ['workspace.snapshots.index', 'snapshots.view', 'Snapshots'],
            ]],
            ['label' => 'My exports', 'icon' => 'icon-download', 'route' => 'workspace.exports.index', 'permission' => null],
        ]],
        ['label' => 'Records', 'items' => [
            ['label' => 'Notes', 'icon' => 'icon-notebook-text', 'route' => 'workspace.notes.index', 'permission' => 'notes.view'],
            ['label' => 'Documents', 'icon' => 'icon-paperclip', 'route' => 'workspace.documents.index', 'permission' => 'documents.view'],
            ['label' => 'Recycle Bin', 'icon' => 'icon-trash-2', 'route' => 'workspace.recycle-bin', 'permission' => 'recycle_bin.view'],
        ]],
        ['label' => 'Setup', 'items' => [
            ['label' => 'Categories', 'icon' => 'icon-folder-tree', 'route' => 'workspace.categories.index', 'permission' => 'categories.view'],
            ['label' => 'Tags', 'icon' => 'icon-tags', 'route' => 'workspace.tags.index', 'permission' => 'categories.view'],
            ['label' => 'Payees and payers', 'icon' => 'icon-contact', 'route' => 'workspace.contacts.index', 'permission' => 'contacts.view'],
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
