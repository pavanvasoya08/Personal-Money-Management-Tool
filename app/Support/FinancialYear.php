<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * A financial year that starts on the 1st of a user-selected month (D-13; April for new users).
 * Dates are calendar dates in the user's own timezone; convert the bounds to UTC for queries with
 * UserTime::localDayStartUtc() / localDayEndUtc().
 */
final class FinancialYear
{
    private function __construct(
        public readonly DateTimeImmutable $start,
        public readonly DateTimeImmutable $end,
        public readonly int $startMonth,
    ) {}

    /** The financial year that contains $date (interpreted as a local calendar date). */
    public static function containing(DateTimeInterface $date, int $startMonth = 4): self
    {
        if ($startMonth < 1 || $startMonth > 12) {
            throw new InvalidArgumentException('The financial year start month must be 1–12.');
        }

        $tz = $date->getTimezone() ?: new DateTimeZone('UTC');
        $year = (int) $date->format('Y');
        if ((int) $date->format('n') < $startMonth) {
            $year--;
        }

        return self::startingIn($year, $startMonth, $tz);
    }

    public static function startingIn(int $year, int $startMonth = 4, ?DateTimeZone $tz = null): self
    {
        $tz ??= new DateTimeZone('UTC');
        $start = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $startMonth), $tz);
        $end = $start->modify('+1 year')->modify('-1 day')->setTime(23, 59, 59);

        return new self($start, $end, $startMonth);
    }

    /** "FY 2026-27" for a year that spans two calendar years, "FY 2026" for a January start. */
    public function label(): string
    {
        $from = (int) $this->start->format('Y');
        $to = (int) $this->end->format('Y');

        return $from === $to ? "FY {$from}" : sprintf('FY %d-%02d', $from, $to % 100);
    }

    public function contains(DateTimeInterface $date): bool
    {
        $day = $date->format('Y-m-d');

        return $day >= $this->start->format('Y-m-d') && $day <= $this->end->format('Y-m-d');
    }

    public function previous(): self
    {
        return self::startingIn((int) $this->start->format('Y') - 1, $this->startMonth, $this->start->getTimezone());
    }
}
