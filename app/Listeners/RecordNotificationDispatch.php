<?php

namespace App\Listeners;

use App\Models\User;
use App\Notifications\PmmMailNotification;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One notification_dispatches row per delivery (U-4, kept 1 year): type, channel, recipient role, status and
 * time only. Never the address, subject, body, code, token or financial value.
 */
class RecordNotificationDispatch
{
    public function handle(NotificationSent|NotificationFailed $event): void
    {
        $notification = $event->notification;
        if (! $notification instanceof PmmMailNotification) {
            return;
        }

        $userId = $event->notifiable instanceof User ? $event->notifiable->getKey() : $notification->subjectUserId;
        if ($userId === null) {
            return;
        }

        $failed = $event instanceof NotificationFailed;

        DB::table('notification_dispatches')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => $userId,
            'notification_type' => Str::limit($notification->dispatchType(), 60, ''),
            'channel' => $event->channel === 'mail' ? 'email' : Str::limit($event->channel, 10, ''),
            'recipient_role' => $notification->recipientRole,
            'notification_id' => null,
            'subject_type' => null,
            'subject_reference' => null,
            'status' => $failed ? 'failed' : 'sent',
            'failure_code' => $failed ? 'transport_error' : null,
            'dispatched_at' => $failed ? null : now('UTC'),
            'created_at' => now('UTC'),
        ]);
    }
}
