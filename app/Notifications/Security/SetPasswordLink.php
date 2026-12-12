<?php

namespace App\Notifications\Security;

use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Welcome email for an account created by the Super Admin: a single-use link to set the first password
 * (account activation). Sent synchronously; nobody else ever sees or sets the password.
 */
class SetPasswordLink extends PmmMailNotification
{
    public function __construct(private readonly string $token, private readonly int $hours)
    {
        parent::__construct();
    }

    public function dispatchType(): string
    {
        return 'account_welcome';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route('password.setup', ['token' => $this->token, 'email' => $notifiable->getEmailForPasswordReset()]);

        return (new MailMessage)
            ->subject('Welcome to '.config('pmm.name'))
            ->greeting('Welcome, '.$notifiable->full_name)
            ->line('An account has been created for you. Set your password to activate it.')
            ->action('Set my password', $url)
            ->line("This link works once and expires in {$this->hours} hours. If it expires, use \"Forgot password\" on the sign-in page.")
            ->line('Your financial workspace is private: administrators manage accounts and security, never your financial records.');
    }
}
