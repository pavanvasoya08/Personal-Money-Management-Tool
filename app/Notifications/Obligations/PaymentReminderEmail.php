<?php

namespace App\Notifications\Obligations;

use App\Notifications\PmmMailNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Reminder emails (sent by the Phase 13 ReminderEngine): EMI installments, subscription renewals, lending and
 * borrowing due dates, credit card bills, recurring transactions waiting for confirmation and custom reminders.
 * They are always sent by email as well as on the dashboard (Preferences shows them as always on). The email names the item and the date, never an amount, and only ever
 * reminds: confirming or paying always happens in the app.
 */
class PaymentReminderEmail extends PmmMailNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly string $kind, private readonly string $subjectLine, private readonly string $line, private readonly string $url)
    {
        parent::__construct();
        $this->afterCommit();
    }

    public function dispatchType(): string
    {
        return $this->kind;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subjectLine)->line($this->line)->action('Open in the app', $this->url)
            ->line('Nothing is paid or recorded automatically: open the app to record it when it happens.');
    }
}
