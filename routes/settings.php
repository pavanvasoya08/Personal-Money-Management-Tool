<?php

use App\Http\Controllers\Account\HistoryController;
use App\Http\Controllers\Account\PreferencesController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use Illuminate\Support\Facades\Route;

/*
| Self-service account routes (prefix /account, names settings.*): profile, preferences, password and security,
| sessions and devices, own login history and activity log. Always available to the signed-in account itself;
| every page acts on the signed-in account only — no account identifier is ever taken from the request.
*/

Route::get('/profile', [ProfileController::class, 'show'])->middleware('permission:profile.view')->name('profile');
Route::put('/profile', [ProfileController::class, 'update'])->middleware('permission:profile.edit')->name('profile.update');
Route::post('/profile/photo', [ProfileController::class, 'updatePhoto'])->middleware('permission:profile.edit')->name('photo.update');
Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->middleware('permission:profile.edit')->name('photo.destroy');
Route::post('/profile/email', [ProfileController::class, 'requestEmail'])->middleware(['permission:profile.edit', 'throttle:pmm-sensitive'])->name('email.request');
Route::post('/profile/mobile', [ProfileController::class, 'requestMobile'])->middleware(['permission:profile.edit', 'throttle:pmm-sensitive'])->name('mobile.request');

Route::get('/preferences', [PreferencesController::class, 'show'])->middleware('permission:preferences.view')->name('preferences');
Route::put('/preferences', [PreferencesController::class, 'update'])->middleware('permission:preferences.edit')->name('preferences.update');

Route::get('/security', [SecurityController::class, 'show'])->middleware('permission:security.manage')->name('security');
Route::middleware(['permission:security.manage', 'throttle:pmm-sensitive'])->group(function (): void {
    Route::post('/security/two-factor', [SecurityController::class, 'startTwoFactor'])->name('two-factor.start');
    Route::post('/security/two-factor/confirm', [SecurityController::class, 'confirmTwoFactor'])->name('two-factor.confirm');
    Route::delete('/security/two-factor', [SecurityController::class, 'disableTwoFactor'])->name('two-factor.disable');
});
Route::middleware(['permission:sessions.manage', 'throttle:pmm-sensitive'])->group(function (): void {
    Route::delete('/security/sessions/{key}', [SecurityController::class, 'destroySession'])->where('key', '[a-f0-9]{32}')->name('sessions.destroy');
    Route::delete('/security/sessions', [SecurityController::class, 'destroyOtherSessions'])->name('sessions.destroy-others');
});

Route::get('/login-history', [HistoryController::class, 'logins'])->middleware('permission:login_history.view')->name('login-history');
Route::get('/activity', [HistoryController::class, 'activity'])->middleware('permission:my_activity.view')->name('activity');
