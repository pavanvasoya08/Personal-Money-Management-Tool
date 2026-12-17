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
            ['label' => 'Dashboard', 'route' => 'workspace.dashboard', 'permission' => 'dashboard.view'],
            ['label' => 'Financial calendar', 'route' => 'workspace.calendar', 'permission' => 'calendar.view'],
        ]],
        ['label' => 'Money', 'items' => [
            ['label' => 'Transactions', 'route' => 'workspace.transactions.index', 'permission' => 'transactions.view'],
            ['label' => 'Accounts', 'route' => 'workspace.accounts.index', 'permission' => 'accounts.view'],
            ['label' => 'Cards', 'route' => 'workspace.cards.index', 'permission' => 'cards.view'],
            ['label' => 'Reconciliation', 'route' => 'workspace.reconciliations.index', 'permission' => 'reconciliation.view'],
        ]],
        ['label' => 'Bills and repayments', 'items' => [
            ['label' => 'Subscriptions', 'route' => 'workspace.subscriptions.index', 'permission' => 'subscriptions.view'],
            ['label' => 'EMI', 'route' => 'workspace.emi.index', 'permission' => 'emi.view'],
            ['label' => 'Recurring', 'route' => 'workspace.recurring.index', 'permission' => 'recurring.view'],
            ['label' => 'Lending and borrowing', 'route' => 'workspace.loans.index', 'permission' => 'loans.view'],
            ['label' => 'Reminders', 'route' => 'workspace.reminders.index', 'permission' => 'reminders.view'],
        ]],
        ['label' => 'Planning', 'items' => [
            ['label' => 'Budgets', 'route' => 'workspace.budgets.index', 'permission' => 'budgets.view'],
            ['label' => 'Financial goals', 'route' => 'workspace.goals.index', 'permission' => 'goals.view'],
            ['label' => 'Net worth', 'route' => 'workspace.net-worth', 'permission' => 'net_worth.view'],
            ['label' => 'What If simulator', 'route' => 'workspace.simulator.index', 'permission' => 'simulator.view'],
        ]],
        // SIM-001: one "Reports" entry; its pages share a tab strip (workspace.reports._hub). [route, permission, tab label]
        ['label' => 'Reports', 'items' => [
            ['label' => 'Reports', 'route' => 'workspace.reports', 'permission' => null, 'hub' => [
                ['workspace.reports', 'reports.view', 'Smart reports'],
                ['workspace.analytics', 'analytics.view', 'Expense analytics'],
                ['workspace.month-comparison', 'month_comparison.view', 'Month-to-month'],
                ['workspace.annual-review', 'annual_review.view', 'Annual review'],
                ['workspace.snapshots.index', 'snapshots.view', 'Snapshots'],
            ]],
            ['label' => 'My exports', 'route' => 'workspace.exports.index', 'permission' => null],
        ]],
        ['label' => 'Records', 'items' => [
            ['label' => 'Notes', 'route' => 'workspace.notes.index', 'permission' => 'notes.view'],
            ['label' => 'Documents', 'route' => 'workspace.documents.index', 'permission' => 'documents.view'],
            ['label' => 'Recycle Bin', 'route' => 'workspace.recycle-bin', 'permission' => 'recycle_bin.view'],
        ]],
        ['label' => 'Setup', 'items' => [
            ['label' => 'Categories', 'route' => 'workspace.categories.index', 'permission' => 'categories.view'],
            ['label' => 'Tags', 'route' => 'workspace.tags.index', 'permission' => 'categories.view'],
            ['label' => 'Payees and payers', 'route' => 'workspace.contacts.index', 'permission' => 'contacts.view'],
        ]],
        ['label' => 'Support', 'items' => [
            ['label' => 'Help & Guides', 'route' => 'help.index', 'permission' => 'help.view'],
        ]],
    ],

    'admin' => [
        ['label' => 'Administration', 'items' => [
            ['label' => 'Admin dashboard', 'route' => 'admin.dashboard', 'permission' => null],
        ]],
        ['label' => 'People', 'items' => [
            ['label' => 'Users', 'route' => 'admin.users.index', 'permission' => 'admin.users.view'],
            ['label' => 'Admin accounts', 'route' => 'admin.admins.index', 'permission' => 'admin.admins.view'],
            ['label' => 'Roles and permissions', 'route' => 'admin.roles.index', 'permission' => 'admin.roles.view'],
        ]],
        ['label' => 'System', 'items' => [
            ['label' => 'Application settings', 'route' => 'admin.settings.edit', 'permission' => 'admin.settings.view'],
            ['label' => 'Payment methods', 'route' => 'admin.payment-methods.index', 'permission' => 'admin.payment_methods.manage'],
        ]],
        ['label' => 'Logs', 'items' => [
            ['label' => 'Login history', 'route' => 'admin.login-history', 'permission' => 'admin.login_history.view'],
            ['label' => 'Activity logs', 'route' => 'admin.activity', 'permission' => 'admin.activity.view'],
            ['label' => 'Audit logs', 'route' => 'admin.audit', 'permission' => 'admin.audit.view'],
        ]],
        ['label' => 'Content', 'items' => [
            ['label' => 'Help articles', 'route' => 'admin.help.index', 'permission' => 'admin.help.view_all'],
        ]],
    ],

    // Account menu (self-service, always permitted for an active account).
    'account' => [
        ['label' => 'My profile', 'route' => 'settings.profile'],
        ['label' => 'Preferences', 'route' => 'settings.preferences'],
        ['label' => 'Password and security', 'route' => 'settings.security'],
        ['label' => 'My activity log', 'route' => 'settings.activity'],
        ['label' => 'Help & Guides', 'route' => 'help.index'],
    ],

];
