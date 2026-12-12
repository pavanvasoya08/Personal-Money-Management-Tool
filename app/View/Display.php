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
}
