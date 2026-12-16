<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Read-only access to application_settings (system values the Super Admin edits in Application Settings).
 * Values are JSON documents. Loaded once per request; call flush() after a change in the same request.
 */
final class AppSettings
{
    /** Fallbacks used only if a row is missing; they equal the approved seeded values. */
    public const DEFAULTS = [
        'otp.code_length' => 6,
        'otp.validity_minutes' => 10,
        'otp.max_attempts' => 5,
        'otp.resend_limit' => 3,
        'otp.resend_window_minutes' => 15,
        'financial_year.default_start_month' => 4,
        'default_timezone' => 'Asia/Kolkata',
        'password.min_length' => 10,
        'password.lock_after' => 5,
        'password.lock_minutes' => 15,
        'session.lifetime_minutes' => 120,
        'session.remember_days' => 30,
        // Phase 13: system defaults for reminder timing (D-14) and the upload limit for attachments.
        'reminders.lead_days' => 3,
        'reminders.overdue_repeat_days' => 3,
        'documents.max_size_kb' => 10240,
    ];

    /** @var array<string, mixed>|null */
    private static ?array $values = null;

    public static function get(string $key, mixed $default = null): mixed
    {
        self::$values ??= DB::table('application_settings')->pluck('value', 'key')
            ->map(fn ($json) => json_decode((string) $json, true))
            ->all();

        return self::$values[$key] ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public static function int(string $key): int
    {
        return (int) self::get($key);
    }

    public static function string(string $key): string
    {
        return (string) self::get($key);
    }

    public static function flush(): void
    {
        self::$values = null;
    }
}
