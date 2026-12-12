<?php

namespace App\Notifications\Security;

use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Self-service mobile change (D-01): confirmed through the registered email. Sent synchronously. No SMS. */
class ConfirmMobileChange extends PmmMailNotification
{
    public function __construct(private readonly string $url, private readonly string $maskedMobile, private readonly int $hours)
    {
        parent::__construct();
    }

    public function dispatchType(): string
    {
        return 'mobile_change_verification';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new mobile number')
            ->line("Confirm that {$this->maskedMobile} should become the mobile number on your account.")
            ->action('Confirm mobile number', $this->url)
            ->line("The link works once and expires in {$this->hours} hours. Until you confirm, your current number stays on the account.")
            ->line('If you did not ask for this change, ignore this email and consider changing your password.');
    }
}
