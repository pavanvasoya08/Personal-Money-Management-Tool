<?php

use App\Http\Controllers\Workspace\AccountsController;
use App\Http\Controllers\Workspace\AnalyticsController;
use App\Http\Controllers\Workspace\AnnualReviewController;
use App\Http\Controllers\Workspace\BankInstitutionsController;
use App\Http\Controllers\Workspace\BudgetsController;
use App\Http\Controllers\Workspace\CalendarController;
use App\Http\Controllers\Workspace\CardsController;
use App\Http\Controllers\Workspace\CategoriesController;
use App\Http\Controllers\Workspace\ContactsController;
use App\Http\Controllers\Workspace\DashboardController;
use App\Http\Controllers\Workspace\DocumentsController;
use App\Http\Controllers\Workspace\EmiController;
use App\Http\Controllers\Workspace\ExportsController;
use App\Http\Controllers\Workspace\GoalsController;
use App\Http\Controllers\Workspace\LoansController;
use App\Http\Controllers\Workspace\MonthComparisonController;
use App\Http\Controllers\Workspace\NetWorthController;
use App\Http\Controllers\Workspace\NoteCategoriesController;
use App\Http\Controllers\Workspace\NotesController;
use App\Http\Controllers\Workspace\ReconciliationsController;
use App\Http\Controllers\Workspace\RecurringController;
use App\Http\Controllers\Workspace\RecycleBinController;
use App\Http\Controllers\Workspace\RemindersController;
use App\Http\Controllers\Workspace\ReportsController;
use App\Http\Controllers\Workspace\SearchController;
use App\Http\Controllers\Workspace\SimulatorController;
use App\Http\Controllers\Workspace\SnapshotsController;
use App\Http\Controllers\Workspace\SubscriptionsController;
use App\Http\Controllers\Workspace\TagsController;
use App\Http\Controllers\Workspace\TransactionImportController;
use App\Http\Controllers\Workspace\TransactionsController;
use Illuminate\Support\Facades\Route;

/*
| Private financial workspace routes (prefix /my, names workspace.*), added module by module. Each route uses
| 'permission:<module>.<action>' and loads records with ->ownedBy($request->user()) so another user's record is
| simply not found (404); the record Policy then checks the permission and ownership again. No administrative
| permission reaches these records. Records are addressed by their display reference (TXN-000001); categories,
| which have none, by id.
*/

Route::get('/dashboard', DashboardController::class)->middleware('permission:dashboard.view')->name('dashboard');
Route::get('/net-worth', NetWorthController::class)->middleware('permission:net_worth.view')->name('net-worth');
// Phase 15: global search (MRD Part 26), own records of modules the user may view, rate-limited.
Route::get('/search', SearchController::class)->middleware(['permission:search.view', 'throttle:60,1'])->name('search');
Route::get('/calendar', CalendarController::class)->middleware('permission:calendar.view')->name('calendar');

// Phase 11: reports, analytics and reviews (view keys), and the user's own background exports (R-8). Each export
// request and download checks the report's own <module>.export key in the Exporter.
Route::get('/reports', ReportsController::class)->middleware('permission:reports.view')->name('reports');
Route::get('/analytics', AnalyticsController::class)->middleware('permission:analytics.view')->name('analytics');
Route::get('/month-comparison', MonthComparisonController::class)->middleware('permission:month_comparison.view')->name('month-comparison');
Route::get('/annual-review', AnnualReviewController::class)->middleware('permission:annual_review.view')->name('annual-review');
Route::get('/exports', [ExportsController::class, 'index'])->name('exports.index');

// Phase 12: financial snapshots (MRD Part 18; D-11, D-20). Generating needs snapshots.create; the controlled
// recalculation needs snapshots.edit and is limited to the owner's own snapshot in SnapshotManager too.
Route::get('/snapshots', [SnapshotsController::class, 'index'])->middleware('permission:snapshots.view')->name('snapshots.index');
Route::post('/snapshots', [SnapshotsController::class, 'store'])->middleware('permission:snapshots.create')->name('snapshots.store');
Route::post('/snapshots/{reference}/recalculate', [SnapshotsController::class, 'recalculate'])->middleware('permission:snapshots.edit')
    ->name('snapshots.recalculate')->where('reference', '[A-Za-z]{3}-[0-9]{1,12}');
Route::post('/exports', [ExportsController::class, 'store'])->middleware('throttle:20,1')->name('exports.store');
Route::get('/exports/{id}/download', [ExportsController::class, 'download'])->where('id', '[0-9A-Za-z]{26}')->name('exports.download');

/**
 * The standard routes of one module: list, create, show, edit, delete (Recycle Bin), restore and permanent
 * delete. Static paths are registered before the {key} paths.
 */
$module = function (string $prefix, string $name, string $controller, string $permission, string $param, string $pattern, bool $show = true): void {
    Route::prefix($prefix)->name($name.'.')->controller($controller)->group(function () use ($permission, $param, $pattern, $show): void {
        Route::get('/', 'index')->middleware("permission:{$permission}.view")->name('index');
        Route::get('/create', 'create')->middleware("permission:{$permission}.create")->name('create');
        Route::post('/', 'store')->middleware("permission:{$permission}.create")->name('store');
        if ($show) {
            Route::get("/{{$param}}", 'show')->middleware("permission:{$permission}.view")->name('show')->where($param, $pattern);
        }
        Route::get("/{{$param}}/edit", 'edit')->middleware("permission:{$permission}.edit")->name('edit')->where($param, $pattern);
        Route::put("/{{$param}}", 'update')->middleware("permission:{$permission}.edit")->name('update')->where($param, $pattern);
        Route::delete("/{{$param}}", 'destroy')->middleware("permission:{$permission}.delete")->name('destroy')->where($param, $pattern);
        Route::post("/{{$param}}/restore", 'restore')->middleware("permission:{$permission}.restore")->name('restore')->where($param, $pattern);
        Route::delete("/{{$param}}/permanent", 'forceDelete')->middleware("permission:{$permission}.perm_delete")->name('force-delete')->where($param, $pattern);
    });
};

$reference = '[A-Za-z]{3}-[0-9]{1,12}';
$ulid = '[0-9A-Za-z]{26}';

// Bank institutions live under Accounts ("Banks" tab) and use the accounts permissions.
$module('accounts/banks', 'banks', BankInstitutionsController::class, 'accounts', 'reference', $reference, show: false);
$module('accounts', 'accounts', AccountsController::class, 'accounts', 'reference', $reference);
$module('cards', 'cards', CardsController::class, 'cards', 'reference', $reference);
$module('contacts', 'contacts', ContactsController::class, 'contacts', 'reference', $reference, show: false);
$module('categories', 'categories', CategoriesController::class, 'categories', 'id', $ulid, show: false);
Route::post('/categories/{id}/archive', [CategoriesController::class, 'archive'])->middleware('permission:categories.edit')->name('categories.archive')->where('id', $ulid);
// Product review MIS-001: tags (labels on transactions and notes) use the categories.* keys ("Categories and tags").
Route::prefix('tags')->name('tags.')->controller(TagsController::class)->group(function () use ($ulid): void {
    Route::get('/', 'index')->middleware('permission:categories.view')->name('index');
    Route::put('/{id}', 'update')->middleware('permission:categories.edit')->where('id', $ulid)->name('update');
    Route::delete('/{id}', 'destroy')->middleware('permission:categories.delete')->where('id', $ulid)->name('destroy');
    Route::post('/{id}/restore', 'restore')->middleware('permission:categories.restore')->where('id', $ulid)->name('restore');
    Route::delete('/{id}/permanent', 'forceDelete')->middleware('permission:categories.perm_delete')->where('id', $ulid)->name('force-delete');
});
$module('transactions', 'transactions', TransactionsController::class, 'transactions', 'reference', $reference);
// Product review NEW-002: statement CSV import (transactions.create). Every row is confirmed by the user on the
// review page; nothing is created automatically.
Route::prefix('transactions/import')->name('transactions.import.')->controller(TransactionImportController::class)->middleware('permission:transactions.create')->group(function (): void {
    Route::get('/', 'create')->name('create');
    Route::post('/', 'upload')->middleware('throttle:20,1')->name('upload');
    Route::get('/columns', 'map')->name('map');
    Route::post('/columns', 'review')->name('review');
    Route::get('/review', 'reviewPage')->name('review-page');
    Route::post('/review', 'store')->name('store');
    Route::post('/cancel', 'cancel')->name('cancel');
});

// Account reconciliation (Phase 7): addressed by id, as reconciliations have no display reference.
$module('reconciliations', 'reconciliations', ReconciliationsController::class, 'reconciliation', 'id', $ulid);

// What If simulator (Phase 12, MRD Part 19): scenarios addressed by id (they have no display reference). The
// simulator only ever writes what_if_scenarios.
$module('simulator', 'simulator', SimulatorController::class, 'simulator', 'id', $ulid);
Route::post('/simulator/{id}/run', [SimulatorController::class, 'run'])->middleware('permission:simulator.edit')->name('simulator.run')->where('id', $ulid);

// Budgets and financial goals (Phase 8).
$module('budgets', 'budgets', BudgetsController::class, 'budgets', 'reference', $reference);
$module('goals', 'goals', GoalsController::class, 'goals', 'reference', $reference);
Route::post('/goals/{reference}/entries', [GoalsController::class, 'contribute'])->middleware('permission:goals.edit')->name('goals.entries.store')->where('reference', $reference);
Route::delete('/goals/{reference}/entries/{entry}', [GoalsController::class, 'removeEntry'])->middleware('permission:goals.edit')->name('goals.entries.destroy')->where(['reference' => $reference, 'entry' => $ulid]);

// Lending and borrowing, EMI, subscriptions and recurring transactions (Phase 9). Recording a payment,
// confirming or skipping an occurrence and changing a status are edits of the record they belong to.
$module('loans', 'loans', LoansController::class, 'loans', 'reference', $reference);
Route::prefix('loans/{reference}')->name('loans.')->controller(LoansController::class)->middleware('permission:loans.edit')->where(['reference' => $reference])->group(function (): void {
    Route::post('/repayments', 'repay')->name('repay');
    Route::post('/write-off', 'writeOff')->name('write-off');
});

Route::get('/emi/calculate', [EmiController::class, 'calculate'])->middleware('permission:emi.create')->name('emi.calculate');
$module('emi', 'emi', EmiController::class, 'emi', 'reference', $reference);
Route::prefix('emi/{reference}')->name('emi.')->controller(EmiController::class)->middleware('permission:emi.edit')->where(['reference' => $reference])->group(function (): void {
    Route::post('/payments', 'pay')->name('pay');
    Route::post('/prepayments', 'prepay')->name('prepay');
    Route::post('/foreclosure', 'foreclose')->name('foreclose');
});

$module('subscriptions', 'subscriptions', SubscriptionsController::class, 'subscriptions', 'reference', $reference);
Route::prefix('subscriptions/{reference}')->name('subscriptions.')->controller(SubscriptionsController::class)->middleware('permission:subscriptions.edit')->where(['reference' => $reference])->group(function () use ($ulid): void {
    Route::post('/payments', 'pay')->name('pay');
    Route::post('/charges/{charge}/skip', 'skip')->name('skip')->where('charge', $ulid);
    Route::post('/status/{action}', 'status')->name('status')->where('action', 'pause|resume|cancel');
});

$module('recurring', 'recurring', RecurringController::class, 'recurring', 'reference', $reference);
Route::prefix('recurring/{reference}')->name('recurring.')->controller(RecurringController::class)->middleware('permission:recurring.edit')->where(['reference' => $reference])->group(function () use ($ulid): void {
    Route::get('/occurrences/{occurrence}/confirm', 'confirmForm')->name('confirm-form')->where('occurrence', $ulid);
    Route::post('/occurrences/{occurrence}/confirm', 'confirm')->name('confirm')->where('occurrence', $ulid);
    Route::post('/occurrences/{occurrence}/skip', 'skip')->name('skip')->where('occurrence', $ulid);
    Route::post('/status/{action}', 'status')->name('status')->where('action', 'pause|resume|end');
});

// Phase 13: Personal Finance Notes (MRD Part 20) with their categories, links and tags; Financial Documents and
// attachments (Parts 14 and 22; files only through the ownership-checked download route); the Reminder System
// (Part 14, A1-07, D-14). Static paths are registered before the {reference} paths.
Route::prefix('notes/categories')->name('notes.categories.')->controller(NoteCategoriesController::class)->group(function () use ($ulid): void {
    Route::get('/', 'index')->middleware('permission:notes.view')->name('index');
    Route::post('/', 'store')->middleware('permission:notes.create')->name('store');
    Route::put('/{id}', 'update')->middleware('permission:notes.edit')->where('id', $ulid)->name('update');
    Route::delete('/{id}', 'destroy')->middleware('permission:notes.delete')->where('id', $ulid)->name('destroy');
    Route::post('/{id}/restore', 'restore')->middleware('permission:notes.restore')->where('id', $ulid)->name('restore');
    Route::delete('/{id}/permanent', 'forceDelete')->middleware('permission:notes.perm_delete')->where('id', $ulid)->name('force-delete');
});
Route::post('/notes/{reference}/pin', [NotesController::class, 'pin'])->middleware('permission:notes.edit')->where('reference', $reference)->name('notes.pin');
Route::post('/notes/{reference}/links', [NotesController::class, 'link'])->middleware('permission:notes.edit')->where('reference', $reference)->name('notes.links.store');
Route::delete('/notes/{reference}/links/{link}', [NotesController::class, 'unlink'])->middleware('permission:notes.edit')->where(['reference' => $reference, 'link' => $ulid])->name('notes.links.destroy');
$module('notes', 'notes', NotesController::class, 'notes', 'reference', $reference);

Route::get('/documents/{reference}/download', [DocumentsController::class, 'download'])->middleware('permission:documents.view')->where('reference', $reference)->name('documents.download');
Route::get('/documents/{reference}/preview', [DocumentsController::class, 'preview'])->middleware('permission:documents.view')->where('reference', $reference)->name('documents.preview');
$module('documents', 'documents', DocumentsController::class, 'documents', 'reference', $reference);

Route::post('/reminders/{reference}/done', [RemindersController::class, 'complete'])->middleware('permission:reminders.edit')->where('reference', $reference)->name('reminders.done');
Route::post('/reminders/{reference}/stop', [RemindersController::class, 'stop'])->middleware('permission:reminders.edit')->where('reference', $reference)->name('reminders.stop');
Route::post('/reminders/{reference}/resume', [RemindersController::class, 'resume'])->middleware('permission:reminders.edit')->where('reference', $reference)->name('reminders.resume');
$module('reminders', 'reminders', RemindersController::class, 'reminders', 'reference', $reference, show: false);

// Phase 14: the central Recycle Bin (MRD Part 25). Each action calls the module's own restore / permanent delete.
Route::get('/recycle-bin', [RecycleBinController::class, 'index'])->middleware('permission:recycle_bin.view')->name('recycle-bin');
Route::post('/recycle-bin/restore', [RecycleBinController::class, 'restore'])->middleware('permission:recycle_bin.restore')->name('recycle-bin.restore');
Route::post('/recycle-bin/delete', [RecycleBinController::class, 'destroy'])->middleware('permission:recycle_bin.perm_delete')->name('recycle-bin.delete');
Route::post('/recycle-bin/empty', [RecycleBinController::class, 'empty'])->middleware('permission:recycle_bin.perm_delete')->name('recycle-bin.empty');
