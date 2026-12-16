<?php

/*
| Help & Guides (MRD Part 21). Contextual help: route name => the slug of the guide shown as "Help" in the page
| header. A link appears only when the guide exists, is published and the reader may read it (HelpLibrary).
*/

return [
    'contextual' => [
        'workspace.dashboard' => 'dashboard',
        'workspace.accounts.index' => 'accounts-and-cards',
        'workspace.cards.index' => 'accounts-and-cards',
        'workspace.transactions.index' => 'recording-transactions',
        'workspace.transactions.create' => 'recording-transactions',
        'workspace.categories.index' => 'categories-and-payees',
        'workspace.contacts.index' => 'categories-and-payees',
        'workspace.budgets.index' => 'budgets-and-goals',
        'workspace.goals.index' => 'budgets-and-goals',
        'workspace.loans.index' => 'lending-borrowing-and-emi',
        'workspace.emi.index' => 'lending-borrowing-and-emi',
        'workspace.subscriptions.index' => 'subscriptions-and-recurring',
        'workspace.recurring.index' => 'subscriptions-and-recurring',
        'workspace.reports' => 'reports-and-exports',
        'workspace.exports.index' => 'reports-and-exports',
        'workspace.snapshots.index' => 'snapshots-and-what-if',
        'workspace.simulator.index' => 'snapshots-and-what-if',
        'workspace.notes.index' => 'notes-and-documents',
        'workspace.documents.index' => 'notes-and-documents',
        'workspace.reminders.index' => 'reminders',
        'workspace.recycle-bin' => 'recycle-bin',
        'settings.activity' => 'activity-and-history',
        'settings.login-history' => 'activity-and-history',
    ],
];
