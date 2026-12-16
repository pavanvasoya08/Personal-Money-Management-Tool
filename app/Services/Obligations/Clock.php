<?php

namespace App\Services\Obligations;

use App\Support\AppSettings;
use App\Support\UserTime;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Dates for the obligation modules, always in the owner's own timezone (stored timestamps are UTC). Reminder
 * timing follows D-14: a reminder's own setting → the user's setting → the system default (Application Settings).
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

    /**
     * Reminder timing (D-14), resolved every time a reminder is scheduled so a changed default reaches every
     * reminder that does not override it.
     *
     * @return array{lead: int, repeat: int}
     */
    public static function reminderTiming(string $userId, ?int $reminderLead = null, ?int $reminderRepeat = null): array
    {
        $row = DB::table('user_settings')->where('user_id', $userId)->first(['reminder_lead_days', 'overdue_repeat_days']);

        return [
            'lead' => max(0, (int) ($reminderLead ?? $row?->reminder_lead_days ?? AppSettings::int('reminders.lead_days'))),
            'repeat' => max(1, (int) ($reminderRepeat ?? $row?->overdue_repeat_days ?? AppSettings::int('reminders.overdue_repeat_days'))),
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
