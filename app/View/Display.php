<?php

namespace App\View;

use App\Support\UserTime;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;

/**
 * Presentation helpers for Blade: UTC values shown in the signed-in user's own timezone and date format.
 * Usage: {{ \App\View\Display::dateTime($row->created_at) }}.
 */
final class Display
{
    /** @var array<string, array{0: string, 1: string}> per signed-in user id */
    private static array $prefs = [];

    public static function dateTime(DateTimeInterface|string|null $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        [$tz, $format] = self::prefs();

        return UserTime::formatDateTime($utc, $tz, $format);
    }

    public static function date(DateTimeInterface|string|null $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        [$tz, $format] = self::prefs();

        return UserTime::formatDate($utc, $tz, $format);
    }

    /**
     * A calendar date with no time of day (an opening date, a DATE column): formatted as it is, never shifted
     * by timezone.
     */
    public static function calendarDate(DateTimeInterface|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '—';
        }
        [, $format] = self::prefs();
        $day = is_string($date) ? substr($date, 0, 10) : $date->format('Y-m-d');

        return \DateTimeImmutable::createFromFormat('!Y-m-d', $day)->format($format);
    }

    /** The month of a UTC moment in the signed-in user's timezone, e.g. "May 2026" (UX-014). */
    public static function monthYear(DateTimeInterface|string|null $utc): string
    {
        if ($utc === null || $utc === '') {
            return '—';
        }
        [$tz] = self::prefs();

        return UserTime::toLocal($utc, $tz)->format('F Y');
    }

    /** Today's date (Y-m-d) in the signed-in user's timezone, for date field defaults. */
    public static function today(): string
    {
        [$tz] = self::prefs();

        return (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');
    }

    /** A login-history or activity event key as words: "password_failed" → "Password failed". */
    public static function event(string $event): string
    {
        return ucfirst(str_replace(['_', '.'], ' ', $event));
    }

    /** @return array{0: string, 1: string} */
    private static function prefs(): array
    {
        $key = (string) (Auth::id() ?? 'guest');
        if (! isset(self::$prefs[$key])) {
            $settings = Auth::user()?->settings;
            self::$prefs[$key] = [$settings?->timezone ?? config('pmm.default_user_timezone'), $settings?->date_format ?? config('pmm.date_format')];
        }

        return self::$prefs[$key];
    }

    /** "820 KB", "2.4 MB" for a file size in bytes. */
    public static function fileSize(int $bytes): string
    {
        return match (true) {
            $bytes >= 1048576 => number_format($bytes / 1048576, 1).' MB',
            $bytes >= 1024 => number_format($bytes / 1024).' KB',
            default => $bytes.' bytes',
        };
    }
}
