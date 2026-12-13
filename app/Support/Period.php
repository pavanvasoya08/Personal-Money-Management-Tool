<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * A reporting or budget period: two local calendar dates, both inclusive, in the user's timezone, with a label.
 * Convert to UTC for queries with UserTime::localDayStartUtc($start) and localDayStartUtc($end + 1 day).
 */
final class Period
{
    public function __construct(
        public readonly string $start,
        public readonly string $end,
        public readonly string $label,
    ) {}

    public function contains(string $date): bool
    {
        return $date >= $this->start && $date <= $this->end;
    }

    /** The day after the last day (exclusive upper bound). */
    public function endExclusive(): string
    {
        return (new DateTimeImmutable($this->end))->modify('+1 day')->format('Y-m-d');
    }

    public function range(): string
    {
        $from = new DateTimeImmutable($this->start);
        $to = new DateTimeImmutable($this->end);

        return $from->format('Y') === $to->format('Y')
            ? $from->format('j M').' – '.$to->format('j M Y')
            : $from->format('j M Y').' – '.$to->format('j M Y');
    }
}
