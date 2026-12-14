<?php

use App\Http\Controllers\Account\PhotoController;
use App\Http\Controllers\NotificationsController;
use App\Http\Responses\HomeRedirect;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Web routes. Workspaces are kept apart by route groups:
|
|   auth.php       sign-in code step, account activation, contact-change links (Fortify adds sign-in, sign-out,
|                  forgot / reset password and password change). No registration.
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

// The start page is the common sign-in page; a signed-in account goes to its own home.
Route::get('/', fn (Request $request) => $request->user() ? redirect(HomeRedirect::for($request->user())) : redirect()->route('login'))->name('home');

require __DIR__.'/auth.php';

Route::middleware(['auth'])->group(function (): void {
    Route::prefix('my')->name('workspace.')->group(__DIR__.'/workspace.php');
    Route::prefix('account')->name('settings.')->group(__DIR__.'/settings.php');
    Route::prefix('help')->name('help.')->group(__DIR__.'/help.php');
    Route::prefix('admin')->name('admin.')->middleware('workspace.admin')->group(__DIR__.'/admin.php');

    // The signed-in user's own dashboard notifications (budget alerts, goals achieved).
    Route::get('/notifications', [NotificationsController::class, 'index'])->middleware('permission:notifications.view')->name('notifications.index');
    Route::get('/notifications/{id}', [NotificationsController::class, 'open'])->middleware('permission:notifications.view')->where('id', '[0-9A-Za-z]{26}')->name('notifications.open');
    Route::post('/notifications/read', [NotificationsController::class, 'readAll'])->middleware('permission:notifications.edit')->name('notifications.read-all');

    // Private profile photos (owner, or an administrator allowed to view that profile).
    Route::get('/photos/{reference}', [PhotoController::class, 'show'])->where('reference', 'USR-[0-9]+')->name('profile-photo');
});

// Local-only component gallery with fictional data (never registered outside APP_ENV=local).
if (app()->environment('local') && config('pmm.component_gallery')) {
    Route::view('/_dev/components', 'dev.components')->name('dev.components');
}
