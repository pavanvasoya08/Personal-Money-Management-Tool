<?php

namespace App\Support;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The one schedule calculator for subscriptions, recurring transactions and EMI installments (Phase 9). Pure date
 * arithmetic on local calendar dates (Y-m-d), no database and no money.
 *
 * Every date is worked out from the anchor (the first date), never from the previous date, so a month-end anchor
 * keeps its day: 31 Jan → 28 Feb (29 in a leap year) → 31 Mar → 30 Apr. A month that is shorter than the anchor's
 * day uses its last day. Weeks and days are exact.
 *
 * Frequencies (Schema): recurring_rules.frequency daily, weekly, monthly, quarterly, yearly (with an interval of
 * N periods); subscriptions.billing_cycle weekly, monthly, quarterly, half_yearly, yearly, custom_days.
 */
final class Recurrence
{
    /** frequency => [unit, size] */
    private const STEPS = [
        'daily' => ['day', 1],
        'weekly' => ['day', 7],
        'monthly' => ['month', 1],
        'quarterly' => ['month', 3],
        'half_yearly' => ['month', 6],
        'yearly' => ['month', 12],
        'custom_days' => ['day', 1],
    ];

    public const RULE_FREQUENCIES = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'yearly' => 'Yearly'];

    public const BILLING_CYCLES = ['weekly' => 'Weekly', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'half_yearly' => 'Half-yearly', 'yearly' => 'Yearly', 'custom_days' => 'Every few days'];

    /**
     * The k-th date of a schedule (k = 0 is the anchor). $every is the interval (every N periods) or, for
     * custom_days, the number of days in a cycle.
     */
    public static function nth(string $anchor, string $frequency, int $every, int $k): string
    {
        [$unit, $size] = self::STEPS[$frequency] ?? throw new InvalidArgumentException("Unknown frequency {$frequency}.");
        if ($every < 1 || $k < 0) {
            throw new InvalidArgumentException('The interval must be at least 1 and the position not negative.');
        }
        $start = new DateTimeImmutable($anchor);
        $steps = $size * $every * $k;

        if ($unit === 'day') {
            return $start->modify("+{$steps} days")->format('Y-m-d');
        }

        $months = (int) $start->format('Y') * 12 + (int) $start->format('n') - 1 + $steps;
        $year = intdiv($months, 12);
        $month = $months % 12 + 1;
        $last = (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');

        return sprintf('%04d-%02d-%02d', $year, $month, min((int) $start->format('j'), $last));
    }

    /** The date one cycle after $date on the schedule that starts at $anchor ($date must be on it). */
    public static function after(string $anchor, string $frequency, int $every, string $date): string
    {
        return self::nth($anchor, $frequency, $every, self::position($anchor, $frequency, $every, $date) + 1);
    }

    /** The first schedule date on or after $date (the anchor itself when $date is earlier). */
    public static function onOrAfter(string $anchor, string $frequency, int $every, string $date): string
    {
        if ($date <= $anchor) {
            return $anchor;
        }
        $k = self::estimate($anchor, $frequency, $every, $date);
        while ($k > 0 && self::nth($anchor, $frequency, $every, $k - 1) >= $date) {
            $k--;
        }
        while (self::nth($anchor, $frequency, $every, $k) < $date) {
            $k++;
        }

        return self::nth($anchor, $frequency, $every, $k);
    }

    /**
     * The dates of the schedule from $from to $to (inclusive), at most $limit of them.
     *
     * @return list<string>
     */
    public static function between(string $anchor, string $frequency, int $every, string $from, string $to, int $limit = 400): array
    {
        $dates = [];
        $date = self::onOrAfter($anchor, $frequency, $every, $from);
        $k = self::position($anchor, $frequency, $every, $date);
        while ($date <= $to && count($dates) < $limit) {
            $dates[] = $date;
            $date = self::nth($anchor, $frequency, $every, ++$k);
        }

        return $dates;
    }

    /** Index of a date that is on the schedule. */
    public static function position(string $anchor, string $frequency, int $every, string $date): int
    {
        $k = self::estimate($anchor, $frequency, $every, $date);
        while ($k > 0 && self::nth($anchor, $frequency, $every, $k) > $date) {
            $k--;
        }
        while (self::nth($anchor, $frequency, $every, $k + 1) <= $date) {
            $k++;
        }
        if (self::nth($anchor, $frequency, $every, $k) !== $date) {
            throw new InvalidArgumentException("{$date} is not on this schedule.");
        }

        return $k;
    }

    /** True when $date is one of the schedule's dates. */
    public static function isOn(string $anchor, string $frequency, int $every, string $date): bool
    {
        return $date >= $anchor && self::onOrAfter($anchor, $frequency, $every, $date) === $date;
    }

    /** Rough position near $date, so long schedules are not walked from the start. */
    private static function estimate(string $anchor, string $frequency, int $every, string $date): int
    {
        [$unit, $size] = self::STEPS[$frequency];
        $a = new DateTimeImmutable($anchor);
        $d = new DateTimeImmutable($date);
        if ($d <= $a) {
            return 0;
        }
        if ($unit === 'day') {
            return intdiv((int) $a->diff($d)->days, $size * $every);
        }
        $months = ((int) $d->format('Y') - (int) $a->format('Y')) * 12 + (int) $d->format('n') - (int) $a->format('n');

        return max(0, intdiv($months, $size * $every));
    }
}
