<?php

namespace App\Services\Obligations;

use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Dates for the obligation modules, always in the owner's own timezone (stored timestamps are UTC). Reminder
 * timing follows the hierarchy user setting → system default (config pmm.reminders).
 */
final class Clock
{
    public static function timezone(string $userId): string
    {
        return (string) (DB::table('user_settings')->where('user_id', $userId)->value('timezone') ?: config('pmm.default_user_timezone'));
    }

    /** Today's local date for the user. */
    public static function today(string $userId): string
    {
        return UserTime::toLocal(now('UTC'), self::timezone($userId))->format('Y-m-d');
    }

    /** Local date of a stored UTC timestamp. */
    public static function localDate(DateTimeInterface|string $utc, string $userId): string
    {
        return UserTime::toLocal($utc, self::timezone($userId))->format('Y-m-d');
    }

    /** "Now" for a datetime-local input. */
    public static function nowInput(string $userId): string
    {
        return UserTime::toLocal(now('UTC'), self::timezone($userId))->format('Y-m-d\TH:i');
    }

    /** A local "Y-m-d H:i" (or "Y-m-d\TH:i") from a form, as UTC for storage. */
    public static function toUtc(string $local, string $userId): string
    {
        return UserTime::toUtc(str_replace('T', ' ', $local), self::timezone($userId))->format('Y-m-d H:i:s');
    }

    /** @return array{lead: int, repeat: int} */
    public static function reminderTiming(string $userId): array
    {
        $row = DB::table('user_settings')->where('user_id', $userId)->first(['reminder_lead_days', 'overdue_repeat_days']);

        return [
            'lead' => (int) ($row?->reminder_lead_days ?? config('pmm.reminders.lead_days', 3)),
            'repeat' => max(1, (int) ($row?->overdue_repeat_days ?? config('pmm.reminders.overdue_repeat_days', 3))),
        ];
    }

    public static function daysBetween(string $from, string $to): int
    {
        $days = (int) (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days;

        return $to < $from ? -$days : $days;
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date))->modify(($days >= 0 ? '+' : '').$days.' days')->format('Y-m-d');
    }
}
