<?php

namespace App\Notifications\Security;

use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Messages\MailMessage;

/** Self-service email change (D-01): the confirmation link goes to the NEW address. Sent synchronously. */
class VerifyNewEmail extends PmmMailNotification
{
    public string $recipientRole = 'new_address';

    public function __construct(private readonly string $url, private readonly int $hours, ?string $subjectUserId)
    {
        parent::__construct();
        $this->subjectUserId = $subjectUserId;
    }

    public function dispatchType(): string
    {
        return 'email_change_verification';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your new email address')
            ->line('Confirm that this address should become the sign-in email for your '.config('pmm.name').' account.')
            ->action('Confirm email address', $this->url)
            ->line("The link works once and expires in {$this->hours} hours. Until you confirm, your current address stays in use.")
            ->line('If you did not ask for this change, ignore this email.');
    }
}
