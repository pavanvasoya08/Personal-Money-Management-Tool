<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Time handling: the database stores UTC; people see and enter their own timezone (user_settings.timezone).
 * occurred_at is the user-entered event time; created_at/updated_at are server-set. Neither is ever
 * substituted for the other.
 */
final class UserTime
{
    public const DATE_FORMAT = 'd M Y';

    public const TIME_FORMAT = 'h:i A';

    /** A stored UTC date-time shown in the user's timezone. */
    public static function toLocal(DateTimeInterface|string $utc, string $timezone): DateTimeImmutable
    {
        $value = is_string($utc) ? new DateTimeImmutable($utc, new DateTimeZone('UTC')) : DateTimeImmutable::createFromInterface($utc);

        return $value->setTimezone(new DateTimeZone($timezone));
    }

    /** A date-time the user entered in their timezone, converted to UTC for storage. */
    public static function toUtc(string $local, string $timezone): DateTimeImmutable
    {
        return (new DateTimeImmutable($local, new DateTimeZone($timezone)))->setTimezone(new DateTimeZone('UTC'));
    }

    public static function formatDate(DateTimeInterface|string $utc, string $timezone, string $format = self::DATE_FORMAT): string
    {
        return self::toLocal($utc, $timezone)->format($format);
    }

    public static function formatDateTime(DateTimeInterface|string $utc, string $timezone, string $dateFormat = self::DATE_FORMAT): string
    {
        return self::toLocal($utc, $timezone)->format($dateFormat.', '.self::TIME_FORMAT);
    }

    /** UTC instant for 00:00:00 of a local calendar date (period and report boundaries). */
    public static function localDayStartUtc(DateTimeInterface|string $localDate, string $timezone): DateTimeImmutable
    {
        $day = is_string($localDate) ? $localDate : $localDate->format('Y-m-d');

        return self::toUtc(substr($day, 0, 10).' 00:00:00', $timezone);
    }

    /** UTC instant for 23:59:59 of a local calendar date. */
    public static function localDayEndUtc(DateTimeInterface|string $localDate, string $timezone): DateTimeImmutable
    {
        $day = is_string($localDate) ? $localDate : $localDate->format('Y-m-d');

        return self::toUtc(substr($day, 0, 10).' 23:59:59', $timezone);
    }
}
