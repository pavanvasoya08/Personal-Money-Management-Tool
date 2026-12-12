<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Notifications\Security\EmailOneTimeCode;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/** Helpers for authentication tests. Codes are read from the faked notification, never from storage. */
trait SignsIn
{
    protected function submitLogin(string $email, string $password, bool $remember = false): TestResponse
    {
        return $this->post('/login', ['email' => $email, 'password' => $password, 'remember' => $remember ? '1' : null]);
    }

    protected function clearLoginThrottle(string $email): void
    {
        RateLimiter::clear(Str::transliterate(Str::lower($email).'|127.0.0.1'));
    }

    /** The newest one-time code emailed to the user (Notification::fake() must be active). */
    protected function lastCodeFor(User $user): string
    {
        $sent = Notification::sent($user, EmailOneTimeCode::class);
        $this->assertNotEmpty($sent, 'No one-time code was emailed.');

        return (fn () => $this->code)->call($sent->last());
    }
}
