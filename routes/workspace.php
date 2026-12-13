<?php

use App\Http\Controllers\Workspace\AccountsController;
use App\Http\Controllers\Workspace\BankInstitutionsController;
use App\Http\Controllers\Workspace\BudgetsController;
use App\Http\Controllers\Workspace\CardsController;
use App\Http\Controllers\Workspace\CategoriesController;
use App\Http\Controllers\Workspace\ContactsController;
use App\Http\Controllers\Workspace\DashboardController;
use App\Http\Controllers\Workspace\GoalsController;
use App\Http\Controllers\Workspace\ReconciliationsController;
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
$module('transactions', 'transactions', TransactionsController::class, 'transactions', 'reference', $reference);

// Account reconciliation (Phase 7): addressed by id, as reconciliations have no display reference.
$module('reconciliations', 'reconciliations', ReconciliationsController::class, 'reconciliation', 'id', $ulid);

// Budgets and financial goals (Phase 8).
$module('budgets', 'budgets', BudgetsController::class, 'budgets', 'reference', $reference);
$module('goals', 'goals', GoalsController::class, 'goals', 'reference', $reference);
Route::post('/goals/{reference}/entries', [GoalsController::class, 'contribute'])->middleware('permission:goals.edit')->name('goals.entries.store')->where('reference', $reference);
Route::delete('/goals/{reference}/entries/{entry}', [GoalsController::class, 'removeEntry'])->middleware('permission:goals.edit')->name('goals.entries.destroy')->where(['reference' => $reference, 'entry' => $ulid]);
