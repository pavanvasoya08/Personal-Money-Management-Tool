<?php

namespace App\Services\Reporting;

use App\Services\Obligations\Clock;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\PeriodCalculator;
use App\Support\Period;
use DateTimeImmutable;

/**
 * The period a report covers (Financial Calculation Rules, "Supported periods"; D-13): a month, a quarter, a
 * financial year (the user's start month), a calendar year, or a custom range of local dates. Built from query
 * parameters or from an export's stored parameters, so a page and its export always cover the same dates.
 *
 * Parameters: period = month | quarter | fy | year | custom; at = any local date inside the period (defaults to
 * today); from / to = the custom range (at most MAX_CUSTOM_DAYS days).
 */
final class ReportPeriod
{
    public const TYPES = ['month' => 'Month', 'quarter' => 'Quarter', 'fy' => 'Financial year', 'year' => 'Calendar year', 'custom' => 'Custom range'];

    public const MAX_CUSTOM_DAYS = 1830;

    private const CALCULATOR = ['month' => 'monthly', 'quarter' => 'quarterly', 'fy' => 'financial_year', 'year' => 'yearly'];

    private function __construct(
        public readonly string $type,
        public readonly Period $period,
        public readonly ?Period $previous,
        public readonly ?Period $next,
    ) {}

    /** @param  array<string, mixed>  $input */
    public static function from(array $input, string $userId, string $default = 'month'): self
    {
        $type = array_key_exists((string) ($input['period'] ?? ''), self::TYPES) ? (string) $input['period'] : $default;
        $today = Clock::today($userId);

        if ($type === 'custom') {
            $from = self::date($input['from'] ?? null);
            $to = self::date($input['to'] ?? null);
            if ($from !== null && $to !== null && $from <= $to && Clock::daysBetween($from, $to) < self::MAX_CUSTOM_DAYS) {
                $label = (new DateTimeImmutable($from))->format('j M Y').' – '.(new DateTimeImmutable($to))->format('j M Y');

                return new self('custom', new Period($from, $to, $label), null, null);
            }
            $type = $default;
        }

        $at = self::date($input['at'] ?? null) ?? $today;
        $calculator = app(PeriodCalculator::class);
        $fy = app(BudgetFigures::class)->fyStart($userId);
        $period = $calculator->containing(self::CALCULATOR[$type], $at, $fy);

        return new self($type, $period, $calculator->previous(self::CALCULATOR[$type], $period, $fy), $calculator->next(self::CALCULATOR[$type], $period, $fy));
    }

    /** The parameters that rebuild this period (stored with an export; links to the previous or next period). */
    public function parameters(?Period $period = null): array
    {
        $period ??= $this->period;

        return $this->type === 'custom' ? ['period' => 'custom', 'from' => $period->start, 'to' => $period->end] : ['period' => $this->type, 'at' => $period->start];
    }

    /** A YYYY-MM-DD or YYYY-MM value as a valid date, or null. */
    public static function date(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}$/', $value)) {
            $value .= '-01';
        }
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]) || (int) $m[1] < 1970 || (int) $m[1] > 2100) {
            return null;
        }

        return $value;
    }
}
