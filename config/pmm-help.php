<?php

/*
| Help & Guides (MRD Part 21). Contextual help: route name => the slug of the guide shown as "Help" in the page
| header. A link appears only when the guide exists, is published and the reader may read it (HelpLibrary).
*/

return [
    'contextual' => [
        'workspace.dashboard' => 'dashboard',
        'workspace.accounts.index' => 'accounts-and-cards',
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
        // HELP-002 (owner-approved product review): more pages, including create, edit and detail pages.
        'workspace.cards.index' => 'credit-cards',
        'workspace.accounts.create' => 'accounts-and-cards', 'workspace.accounts.edit' => 'accounts-and-cards', 'workspace.accounts.show' => 'accounts-and-cards',
        'workspace.cards.create' => 'credit-cards', 'workspace.cards.edit' => 'credit-cards', 'workspace.cards.show' => 'credit-cards',
        'workspace.transactions.edit' => 'recording-transactions', 'workspace.transactions.show' => 'recording-transactions',
        'workspace.categories.create' => 'categories-and-payees', 'workspace.contacts.create' => 'categories-and-payees', 'workspace.tags.index' => 'categories-and-payees',
        'workspace.budgets.create' => 'budgets-and-goals', 'workspace.budgets.show' => 'budgets-and-goals', 'workspace.budgets.edit' => 'budgets-and-goals',
        'workspace.goals.create' => 'budgets-and-goals', 'workspace.goals.show' => 'budgets-and-goals', 'workspace.goals.edit' => 'budgets-and-goals',
        'workspace.loans.create' => 'lending-borrowing-and-emi', 'workspace.loans.show' => 'lending-borrowing-and-emi', 'workspace.loans.edit' => 'lending-borrowing-and-emi',
        'workspace.emi.create' => 'lending-borrowing-and-emi', 'workspace.emi.show' => 'lending-borrowing-and-emi', 'workspace.emi.edit' => 'lending-borrowing-and-emi',
        'workspace.subscriptions.create' => 'subscriptions-and-recurring', 'workspace.subscriptions.show' => 'subscriptions-and-recurring', 'workspace.subscriptions.edit' => 'subscriptions-and-recurring',
        'workspace.recurring.create' => 'subscriptions-and-recurring', 'workspace.recurring.show' => 'subscriptions-and-recurring', 'workspace.recurring.edit' => 'subscriptions-and-recurring',
        'workspace.notes.create' => 'notes-and-documents', 'workspace.notes.show' => 'notes-and-documents', 'workspace.documents.create' => 'notes-and-documents', 'workspace.documents.show' => 'notes-and-documents',
        'workspace.reminders.create' => 'reminders',
        'workspace.calendar' => 'financial-calendar',
        'workspace.net-worth' => 'net-worth',
        'workspace.reconciliations.index' => 'reconciliation', 'workspace.reconciliations.create' => 'reconciliation', 'workspace.reconciliations.show' => 'reconciliation',
        'workspace.analytics' => 'reports-and-exports', 'workspace.month-comparison' => 'reports-and-exports', 'workspace.annual-review' => 'reports-and-exports',
        'workspace.search' => 'search-and-app',
        'workspace.transactions.import.create' => 'recording-transactions', 'workspace.transactions.import.map' => 'recording-transactions', 'workspace.transactions.import.review-page' => 'recording-transactions',
        'settings.security' => 'security-and-sign-in',
        'settings.preferences' => 'glossary',
    ],
];
