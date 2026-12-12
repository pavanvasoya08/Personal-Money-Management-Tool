<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Base for every PMM email. Each delivery writes one notification_dispatches row (U-4) through
 * App\Listeners\RecordNotificationDispatch: the type, channel, recipient role and status only — never the
 * address, subject, body, code, token or any financial value.
 *
 * Emails that carry a one-time code or a single-use link are sent synchronously (notifyNow) and never
 * queued, so the secret is never stored in the jobs table. Informational notices may be queued.
 */
abstract class PmmMailNotification extends Notification
{
    /** notification_dispatches.notification_type */
    abstract public function dispatchType(): string;

    /** notification_dispatches.recipient_role: account_address, previous_address, new_address or registered_address. */
    public string $recipientRole = 'account_address';

    /** The account the notice is about (needed when it is sent to an address that is not the account's own). */
    public ?string $subjectUserId = null;

    public function __construct()
    {
        $this->id = (string) Str::ulid();
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }
}
