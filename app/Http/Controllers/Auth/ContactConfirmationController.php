<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Accounts\ContactChangeService;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Self-service email / mobile confirmation links (D-01). Opening the link only shows a confirm button, so an
 * email scanner that pre-opens links cannot complete the change; the POST with the token does.
 */
class ContactConfirmationController extends Controller
{
    public function show(string $request, string $token, string $kind): View
    {
        return view('auth.contact-confirm', [
            'kind' => $kind,
            'action' => route($kind === 'email' ? 'settings.email.confirm.store' : 'settings.mobile.confirm.store', ['request' => $request, 'token' => $token]),
        ]);
    }

    public function email(ContactChangeService $changes, string $request, string $token): View
    {
        try {
            $user = $changes->confirmEmailChange($request, $token);
        } catch (ValidationException $e) {
            return view('auth.contact-confirmed', ['ok' => false, 'title' => 'Email not changed', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return view('auth.contact-confirmed', ['ok' => true, 'title' => 'Email address confirmed', 'message' => "You now sign in with {$user->email}."]);
    }

    public function mobile(ContactChangeService $changes, string $request, string $token): View
    {
        try {
            $changes->confirmMobileChange($request, $token);
        } catch (ValidationException $e) {
            return view('auth.contact-confirmed', ['ok' => false, 'title' => 'Mobile number not changed', 'message' => collect($e->errors())->flatten()->first()]);
        }

        return view('auth.contact-confirmed', ['ok' => true, 'title' => 'Mobile number confirmed', 'message' => 'The new mobile number is now on your account.']);
    }
}
