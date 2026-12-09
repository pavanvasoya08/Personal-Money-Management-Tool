<?php

use Illuminate\Support\Facades\Route;

/*
| Web routes. Workspaces are kept apart by route groups:
|
|   auth.php       guest sign-in, one-time code and password routes (authentication phase). No registration.
|   workspace.php  /my/…     the signed-in user's own private financial workspace   (names: workspace.*)
|   admin.php      /admin/…  administration — Super Admin and Admin only            (names: admin.*)
|   settings.php   /account/… profile, preferences, security, own activity          (names: settings.*)
|   help.php       /help/…   Help & Guides, permission-aware                        (names: help.*)
|
| Every group requires authentication; administrative routes also require an administration-capable account
| and a permission key per route ('permission:admin.users.view'). URLs use display references, never internal
| ULIDs as the user-facing identifier. Modules add their routes in their own phase — there are no placeholder
| routes for unfinished modules.
*/

Route::view('/', 'home')->name('home');

require __DIR__.'/auth.php';

Route::middleware(['auth'])->group(function (): void {
    Route::prefix('my')->name('workspace.')->group(__DIR__.'/workspace.php');
    Route::prefix('account')->name('settings.')->group(__DIR__.'/settings.php');
    Route::prefix('help')->name('help.')->group(__DIR__.'/help.php');
    Route::prefix('admin')->name('admin.')->middleware('workspace.admin')->group(__DIR__.'/admin.php');
});

// Local-only component gallery with fictional data (never registered outside APP_ENV=local).
if (app()->environment('local') && config('pmm.component_gallery')) {
    Route::view('/_dev/components', 'dev.components')->name('dev.components');
}
