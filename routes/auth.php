<?php

use App\Http\Controllers\Auth\ContactConfirmationController;
use App\Http\Controllers\Auth\EmailCodeChallengeController;
use App\Http\Controllers\Auth\SetPasswordController;
use Illuminate\Support\Facades\Route;

/*
| Authentication. Laravel Fortify registers the common sign-in page (GET/POST /login), sign-out (POST /logout),
| forgot / reset password (/forgot-password, /reset-password/{token}) and the password change endpoint
| (PUT /user/password). There is no registration route (A1-04): config/fortify.php does not enable it.
| PMM adds the email one-time code step, account activation (set password) and contact-change confirmation.
*/

Route::middleware(['guest', 'throttle:pmm-otp'])->group(function (): void {
    Route::get('/two-factor/email', [EmailCodeChallengeController::class, 'show'])->name('two-factor.email');
    Route::post('/two-factor/email', [EmailCodeChallengeController::class, 'verify'])->name('two-factor.email.verify');
    Route::post('/two-factor/email/resend', [EmailCodeChallengeController::class, 'resend'])->name('two-factor.email.resend');
    Route::post('/two-factor/email/cancel', [EmailCodeChallengeController::class, 'cancel'])->name('two-factor.email.cancel');
});

Route::middleware(['guest', 'throttle:pmm-sensitive'])->group(function (): void {
    Route::get('/set-password/{token}', [SetPasswordController::class, 'show'])->name('password.setup');
    Route::post('/set-password', [SetPasswordController::class, 'store'])->name('password.setup.store');
});

// Self-service contact change links (D-01): usable whether or not the person is signed in; the token is the proof.
Route::middleware('throttle:pmm-sensitive')->group(function (): void {
    Route::get('/contact-change/email/{request}/{token}', [ContactConfirmationController::class, 'show'])->defaults('kind', 'email')->name('settings.email.confirm');
    Route::post('/contact-change/email/{request}/{token}', [ContactConfirmationController::class, 'email'])->name('settings.email.confirm.store');
    Route::get('/contact-change/mobile/{request}/{token}', [ContactConfirmationController::class, 'show'])->defaults('kind', 'mobile')->name('settings.mobile.confirm');
    Route::post('/contact-change/mobile/{request}/{token}', [ContactConfirmationController::class, 'mobile'])->name('settings.mobile.confirm.store');
});
