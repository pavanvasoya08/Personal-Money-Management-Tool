<?php

use App\Http\Controllers\Admin\AccountActionsController;
use App\Http\Controllers\Admin\AccountsController;
use App\Http\Controllers\Admin\AdminPermissionsController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\LogsController;
use App\Http\Controllers\Admin\PaymentMethodsController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SettingsController;
use Illuminate\Support\Facades\Route;

/*
| Administration routes (prefix /admin, names admin.*; group middleware 'workspace.admin'). Each route adds
| 'permission:admin.…' and every action on an account is authorized again by UserAccountPolicy. Administration
| never reads financial tables; activity and login screens read only admin_activity_view and admin_login_view
| (A1-14). Accounts are addressed by display reference (USR-000001), never by internal ULID.
*/

Route::get('/', DashboardController::class)->name('dashboard');

// Regular User accounts (admin.users.*)
Route::prefix('users')->name('users.')->group(function (): void {
    Route::get('/', [AccountsController::class, 'index'])->middleware('permission:admin.users.view')->defaults('type', 'regular')->name('index');
    Route::get('/create', [AccountsController::class, 'create'])->middleware('permission:admin.users.create')->defaults('type', 'regular')->name('create');
    Route::post('/', [AccountsController::class, 'store'])->middleware('permission:admin.users.create')->defaults('type', 'regular')->name('store');
    Route::get('/{account}', [AccountsController::class, 'show'])->defaults('type', 'regular')->name('show');
    Route::get('/{account}/edit', [AccountsController::class, 'edit'])->defaults('type', 'regular')->name('edit');
    Route::put('/{account}', [AccountsController::class, 'update'])->defaults('type', 'regular')->name('update');
});

// Admin accounts (Reserved: admin.admins.*)
Route::prefix('admins')->name('admins.')->group(function (): void {
    Route::get('/', [AccountsController::class, 'index'])->middleware('permission:admin.admins.view')->defaults('type', 'admin')->name('index');
    Route::get('/create', [AccountsController::class, 'create'])->middleware('permission:admin.admins.create')->defaults('type', 'admin')->name('create');
    Route::post('/', [AccountsController::class, 'store'])->middleware('permission:admin.admins.create')->defaults('type', 'admin')->name('store');
    Route::get('/{account}', [AccountsController::class, 'show'])->defaults('type', 'admin')->name('show');
    Route::get('/{account}/edit', [AccountsController::class, 'edit'])->defaults('type', 'admin')->name('edit');
    Route::put('/{account}', [AccountsController::class, 'update'])->defaults('type', 'admin')->name('update');
    Route::get('/{account}/permissions', [AdminPermissionsController::class, 'edit'])->middleware('permission:admin.admins.permissions')->name('permissions');
    Route::put('/{account}/permissions', [AdminPermissionsController::class, 'update'])->middleware('permission:admin.admins.permissions')->name('permissions.update');
});

// Account actions for either type; each one is authorized by UserAccountPolicy for its target.
Route::prefix('accounts/{account}')->name('accounts.')->middleware('throttle:pmm-sensitive')->group(function (): void {
    Route::post('/status', [AccountActionsController::class, 'status'])->name('status');
    Route::post('/unlock', [AccountActionsController::class, 'unlock'])->name('unlock');
    Route::post('/password-link', [AccountActionsController::class, 'passwordReset'])->name('password-link');
    Route::post('/revoke-sessions', [AccountActionsController::class, 'revokeSessions'])->name('revoke-sessions');
    Route::post('/reset-two-factor', [AccountActionsController::class, 'resetTwoFactor'])->name('reset-two-factor');
    Route::put('/role', [AccountActionsController::class, 'assignRole'])->name('role');
    Route::delete('/', [AccountActionsController::class, 'destroy'])->name('destroy');
});

// Roles for Regular Users (admin.roles.*)
Route::prefix('roles')->name('roles.')->group(function (): void {
    Route::get('/', [RolesController::class, 'index'])->middleware('permission:admin.roles.view')->name('index');
    Route::get('/create', [RolesController::class, 'create'])->middleware('permission:admin.roles.create')->name('create');
    Route::post('/', [RolesController::class, 'store'])->middleware('permission:admin.roles.create')->name('store');
    Route::get('/{role}', [RolesController::class, 'edit'])->middleware('permission:admin.roles.view')->name('edit');
    Route::put('/{role}', [RolesController::class, 'update'])->middleware('permission:admin.roles.edit')->name('update');
    Route::delete('/{role}', [RolesController::class, 'destroy'])->middleware('permission:admin.roles.delete')->name('destroy');
});

Route::get('/settings', [SettingsController::class, 'edit'])->middleware('permission:admin.settings.view')->name('settings.edit');
Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:admin.settings.edit')->name('settings.update');

Route::get('/login-history', [LogsController::class, 'loginHistory'])->middleware('permission:admin.login_history.view')->name('login-history');
Route::get('/activity', [LogsController::class, 'activity'])->middleware('permission:admin.activity.view')->name('activity');
Route::get('/audit', [LogsController::class, 'audit'])->middleware('permission:admin.audit.view')->name('audit');

// System payment-method list (admin.payment_methods.manage). Audited; a method in use is deactivated, never deleted.
Route::prefix('payment-methods')->name('payment-methods.')->middleware('permission:admin.payment_methods.manage')->controller(PaymentMethodsController::class)->group(function (): void {
    Route::get('/', 'index')->name('index');
    Route::post('/', 'store')->name('store');
    Route::put('/{id}', 'update')->name('update')->where('id', '[0-9A-Za-z]{26}');
    Route::delete('/{id}', 'destroy')->name('destroy')->where('id', '[0-9A-Za-z]{26}');
});

// Help & Guides management (A1-11; admin.help.* are Reserved for the Super Admin). Never deleted: publish / unpublish.
Route::prefix('help')->name('help.')->controller(HelpController::class)->group(function (): void {
    Route::get('/', 'index')->middleware('permission:admin.help.view_all')->name('index');
    Route::get('/create', 'create')->middleware('permission:admin.help.create')->name('create');
    Route::post('/', 'store')->middleware('permission:admin.help.create')->name('store');
    Route::get('/categories', 'categories')->middleware('permission:admin.help.categories')->name('categories');
    Route::post('/categories', 'storeCategory')->middleware('permission:admin.help.categories')->name('categories.store');
    Route::put('/categories/{id}', 'updateCategory')->middleware('permission:admin.help.categories')->where('id', '[0-9A-Za-z]{26}')->name('categories.update');
    Route::post('/media', 'storeMedia')->middleware(['permission:admin.help.media', 'throttle:30,1'])->name('media.store');
    Route::get('/{id}/edit', 'edit')->middleware('permission:admin.help.edit')->where('id', '[0-9A-Za-z]{26}')->name('edit');
    Route::put('/{id}', 'update')->middleware('permission:admin.help.edit')->where('id', '[0-9A-Za-z]{26}')->name('update');
    Route::post('/{id}/publish', 'publish')->middleware('permission:admin.help.publish')->where('id', '[0-9A-Za-z]{26}')->name('publish');
    Route::post('/{id}/unpublish', 'unpublish')->middleware('permission:admin.help.unpublish')->where('id', '[0-9A-Za-z]{26}')->name('unpublish');
});
