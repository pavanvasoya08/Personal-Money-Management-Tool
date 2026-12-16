<?php

use App\Http\Controllers\HelpController;
use Illuminate\Support\Facades\Route;

/*
| Help & Guides routes (prefix /help, names help.*): published articles only, filtered by the reader's module
| permissions (list, search, related links and direct URLs alike).
*/

Route::middleware('permission:help.view')->group(function (): void {
    Route::get('/', [HelpController::class, 'index'])->name('index');
    Route::get('/media/{id}', [HelpController::class, 'media'])->where('id', '[0-9A-Za-z]{26}')->name('media');
    Route::get('/{slug}', [HelpController::class, 'show'])->where('slug', '[a-z0-9-]{1,200}')->name('show');
});
