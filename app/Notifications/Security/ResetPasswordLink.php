<?php

namespace App\Notifications\Security;

use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Password reset link (Fortify broker token). Sent synchronously; the token is never stored in plain form. */
class ResetPasswordLink extends PmmMailNotification
{
    public function __construct(private readonly string $token)
    {
        parent::__construct();
    }

    public function dispatchType(): string
    {
        return 'password_reset_link';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire', 60);
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);

        return (new MailMessage)
            ->subject('Reset your '.config('pmm.name').' password')
            ->line('We received a request to reset the password for your account.')
            ->action('Reset password', $url)
            ->line("The link works once and expires in {$minutes} minutes.")
            ->line('If you did not ask for this, you can ignore this email; your password stays the same.');
    }
}
