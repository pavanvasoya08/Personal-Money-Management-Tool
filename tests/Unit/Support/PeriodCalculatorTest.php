<?php

namespace Tests\Unit\Support;

use App\Services\Planning\BudgetFigures;
use App\Services\Planning\GoalManager;
use App\Services\Planning\PeriodCalculator;
use App\Support\Period;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Budget and reporting periods (Financial Calculation Rules T-37, month ends, leap years) and progress rounding. */
class PeriodCalculatorTest extends TestCase
{
    public function test_months_handle_every_length_and_leap_years(): void
    {
        $p = new PeriodCalculator;
        $this->assertSame(['2028-02-01', '2028-02-29', 'February 2028'], $this->parts($p->containing('monthly', '2028-02-10', 4)));
        $this->assertSame(['2027-02-01', '2027-02-28'], array_slice($this->parts($p->containing('monthly', '2027-02-28', 4)), 0, 2));
        $this->assertSame('2026-02-01', $p->next('monthly', $p->containing('monthly', '2026-01-31', 4), 4)->start);
        $this->assertSame('2025-12-01', $p->previous('monthly', $p->containing('monthly', '2026-01-31', 4), 4)->start);
    }

    public function test_t37_financial_years_and_their_quarters(): void
    {
        $p = new PeriodCalculator;
        $this->assertSame(['2026-04-01', '2027-03-31', 'FY 2026-27'], $this->parts($p->containing('financial_year', '2026-04-01', 4)));
        $this->assertSame(['2025-04-01', '2026-03-31', 'FY 2025-26'], $this->parts($p->containing('financial_year', '2026-03-31', 4)));
        $this->assertSame(['2026-01-01', '2026-12-31', 'FY 2026'], $this->parts($p->containing('financial_year', '2026-07-01', 1)));
        $this->assertSame(['2027-01-01', '2027-03-31', 'Q4 FY 2026-27'], $this->parts($p->containing('quarterly', '2027-02-14', 4)));
        $this->assertSame(['2026-04-01', '2026-06-30', 'Q1 FY 2026-27'], $this->parts($p->containing('quarterly', '2026-06-30', 4)));
        $this->assertSame('2026-07-01', $p->next('quarterly', $p->containing('quarterly', '2026-05-01', 4), 4)->start);
        $this->assertSame(['2026-01-01', '2026-12-31', '2026'], $this->parts($p->containing('calendar_year', '2026-08-08', 4)));
    }

    public function test_progress_is_rounded_half_up_to_one_decimal(): void
    {
        $this->assertSame('83.3', BudgetFigures::measure('12000.00', '10000.00')['progress']);
        $this->assertSame('66.7', BudgetFigures::measure('3.00', '2.00')['progress']);
        $this->assertSame(['150.0', 100, true], array_values(array_intersect_key(BudgetFigures::measure('100.00', '150.00'), array_flip(['progress', 'bar', 'over']))));
        $this->assertSame('0.0', BudgetFigures::measure('100.00', '-20.00')['progress'], 'Refunds larger than spending show 0%.');
    }

    public function test_whole_months_left_for_goals(): void
    {
        $this->assertSame(11, GoalManager::wholeMonthsBetween(new DateTimeImmutable('2026-05-15'), new DateTimeImmutable('2027-04-15')));
        $this->assertSame(10, GoalManager::wholeMonthsBetween(new DateTimeImmutable('2026-05-15'), new DateTimeImmutable('2027-04-14')));
        $this->assertSame(1, GoalManager::wholeMonthsBetween(new DateTimeImmutable('2026-05-15'), new DateTimeImmutable('2026-05-20')));
        $this->assertNull(GoalManager::wholeMonthsBetween(new DateTimeImmutable('2026-05-15'), new DateTimeImmutable('2026-05-15')));
    }

    /** @return list<string> */
    private function parts(Period $period): array
    {
        return [$period->start, $period->end, $period->label];
    }
}
