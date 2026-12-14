<?php

namespace App\Notifications\Planning;

use App\Notifications\PmmMailNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Budget-alert and goal-achieved emails (D-12, U-2, N-6): on by default for every account type, and the user can
 * turn each off in Preferences; the dashboard notification is always sent. The email names the budget or goal
 * and the percentage only, never an amount, and links to the page in the app.
 */
class PlanningEmail extends PmmMailNotification implements ShouldQueue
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
            ->line('You can turn these emails off in My account → Preferences.');
    }
}
