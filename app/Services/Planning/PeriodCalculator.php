<?php

namespace App\Services\Planning;

use App\Support\FinancialYear;
use App\Support\Period;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Period boundaries for budgets and reports (Financial Calculation Rules, "Financial year and reporting
 * periods"). All dates are local calendar dates in the user's timezone.
 *
 * - monthly: the 1st to the last day of a calendar month (any month length, February and leap years).
 * - quarterly: financial-year quarters; Q1 is the first three months from the user's start month.
 * - financial_year: from the 1st of the user's start month for one year ("FY 2026-27"; "FY 2026" for January).
 * - yearly (Schema value; shown as "Calendar year"): 1 January to 31 December.
 * - custom: two dates chosen by the user; it never repeats.
 *
 * A change of the financial-year start month applies to periods worked out after it (the current and later
 * ones); stored budget history keeps the boundaries it was recorded with.
 */
final class PeriodCalculator
{
    public const TYPES = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly (financial-year quarters)',
        'financial_year' => 'Financial year',
        'yearly' => 'Calendar year',
        'custom' => 'Custom dates (one period)',
    ];

    /** The period of $type containing the local date $date. Not for 'custom', whose dates are fixed. */
    public function containing(string $type, string $date, int $fyStartMonth): Period
    {
        $d = new DateTimeImmutable($date);
        $year = (int) $d->format('Y');
        $month = (int) $d->format('n');

        switch ($type) {
            case 'monthly':
                $start = $d->modify('first day of this month');

                return new Period($start->format('Y-m-d'), $start->modify('last day of this month')->format('Y-m-d'), $start->format('F Y'));

            case 'quarterly':
                $fy = FinancialYear::containing($d, $fyStartMonth);
                $offset = ($month - $fyStartMonth + 12) % 12;
                $quarter = intdiv($offset, 3);
                $start = $fy->start->modify('+'.($quarter * 3).' months');
                $end = $start->modify('+3 months')->modify('-1 day');

                return new Period($start->format('Y-m-d'), $end->format('Y-m-d'), 'Q'.($quarter + 1).' '.$fy->label());

            case 'financial_year':
                $fy = FinancialYear::containing($d, $fyStartMonth);

                return new Period($fy->start->format('Y-m-d'), $fy->end->format('Y-m-d'), $fy->label());

            case 'yearly':
                return new Period("{$year}-01-01", "{$year}-12-31", (string) $year);
        }

        throw new InvalidArgumentException("No repeating period of type {$type}.");
    }

    /** The period right after $period (same type). */
    public function next(string $type, Period $period, int $fyStartMonth): Period
    {
        return $this->containing($type, $period->endExclusive(), $fyStartMonth);
    }

    /** The period right before $period (same type). */
    public function previous(string $type, Period $period, int $fyStartMonth): Period
    {
        return $this->containing($type, (new DateTimeImmutable($period->start))->modify('-1 day')->format('Y-m-d'), $fyStartMonth);
    }
}
