<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Responses\HomeRedirect;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Guests go to the one common sign-in page; signed-in users visiting guest pages go to their home.
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => HomeRedirect::for($request->user()));

        // Sessions end when the password changes elsewhere (AuthenticateSession) or the account is deactivated.
        $middleware->web(append: [AuthenticateSession::class, EnsureAccountIsActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never echo secrets in validation redirects.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'code', 'token']);
    })->create();
