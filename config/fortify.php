<?php

use Laravel\Fortify\Features;

/*
| Laravel Fortify (approved D-18, U-6). Only the approved features are on:
| - no registration (A1-04): Features::registration() is deliberately absent, so no /register route exists;
| - no Fortify two-factor (authenticator apps are rejected, R-4): PMM's email code is used instead;
| - no Fortify email-verification screen: an account's email is verified by its welcome set-password link.
*/

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'auth_middleware' => 'auth',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/my/dashboard',
    'prefix' => '',
    'domain' => null,

    // Login throttling is done inside the pipeline (EnsureLoginIsNotThrottled, per email + IP), on top of the
    // account lockout policy (password.lock_after / password.lock_minutes).
    'limiters' => [
        'login' => null,
    ],

    'paths' => [],
    'redirects' => [],

    'views' => true,

    'features' => [
        Features::resetPasswords(),
        Features::updatePasswords(),
    ],
];
