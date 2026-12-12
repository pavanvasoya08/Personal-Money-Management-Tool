<?php

namespace App\Notifications\Security;

use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** The email one-time code (R-4). Sent synchronously; the code exists only in this email. */
class EmailOneTimeCode extends PmmMailNotification
{
    public function __construct(private readonly string $code, private readonly string $purpose, private readonly int $minutes)
    {
        parent::__construct();
    }

    public function dispatchType(): string
    {
        return $this->purpose === 'two_factor_setup' ? 'two_factor_setup_code' : 'sign_in_code';
    }

    public function toMail(object $notifiable): MailMessage
    {
        $what = $this->purpose === 'two_factor_setup' ? 'turn on two-step verification' : 'finish signing in';

        return (new MailMessage)
            ->subject('Your '.config('pmm.name').' code')
            ->greeting('Your verification code')
            ->line("Use this code to {$what}. It is valid for {$this->minutes} minutes and works once.")
            ->line('**'.$this->code.'**')
            ->line('If you did not try to sign in, change your password. Nobody from '.config('pmm.name').' will ever ask you for this code.');
    }
}
