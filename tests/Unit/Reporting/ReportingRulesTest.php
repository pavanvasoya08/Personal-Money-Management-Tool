<?php

namespace Tests\Unit\Reporting;

use App\Services\Exports\ExportWriter;
use App\Services\Reporting\CurrentPosition;
use App\Services\Reporting\FinancialCalendar;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

/** Phase 10 arithmetic that needs no database: the subscription monthly estimate and the calendar grid. */
class ReportingRulesTest extends TestCase
{
    public function test_the_monthly_subscription_cost_follows_the_rules_example_and_factors(): void
    {
        $s = fn (string $amount, string $cycle, ?int $days = null) => (object) ['amount' => $amount, 'billing_cycle' => $cycle, 'cycle_days' => $days];

        // Rules example: streaming ₹649.00 monthly + cloud storage ₹1,950.00 yearly = ₹811.50.
        $this->assertSame('811.50', CurrentPosition::monthlyCost([$s('649.00', 'monthly'), $s('1950.00', 'yearly')]));
        $this->assertSame('433.33', CurrentPosition::monthlyCost([$s('100.00', 'weekly')]), '100 × 52 ÷ 12 = 433.333…');
        $this->assertSame('100.00', CurrentPosition::monthlyCost([$s('300.00', 'quarterly')]));
        $this->assertSame('100.00', CurrentPosition::monthlyCost([$s('600.00', 'half_yearly')]));
        $this->assertSame('304.38', CurrentPosition::monthlyCost([$s('300.00', 'custom_days', 30)]), '300 × 30.4375 ÷ 30 = 304.375, half up');
        // Exact sum, rounded once: three weekly ₹1.00 subscriptions = 13 ÷ 3 = 13.00, not 3 × 4.33 = 12.99.
        $this->assertSame('13.00', CurrentPosition::monthlyCost([$s('1.00', 'weekly'), $s('1.00', 'weekly'), $s('1.00', 'weekly')]));
        $this->assertSame('0.00', CurrentPosition::monthlyCost([]));
    }

    public function test_the_calendar_grid_starts_on_monday_and_pads_the_month(): void
    {
        // December 2026 starts on a Tuesday and ends on a Thursday.
        $weeks = FinancialCalendar::weeks('2026-12-01', '2026-12-31');
        $this->assertCount(5, $weeks);
        $this->assertSame([null, '2026-12-01', '2026-12-02'], array_slice($weeks[0], 0, 3));
        $this->assertSame(['2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31', null, null, null], $weeks[4]);
        // February 2027 starts on a Monday: four full weeks, no padding.
        $this->assertSame([4, '2027-02-01', '2027-02-28'], [count(FinancialCalendar::weeks('2027-02-01', '2027-02-28')), FinancialCalendar::weeks('2027-02-01', '2027-02-28')[0][0], FinancialCalendar::weeks('2027-02-01', '2027-02-28')[3][6]]);
        $this->assertSame('2027-03', FinancialCalendar::month('2027-03', 'ignored'));
    }

    public function test_percentage_change_follows_the_comparison_rule(): void
    {
        // % change = change ÷ |comparison| × 100, one decimal, half up; "new" (null) when the comparison is 0.
        $this->assertSame('12.5', Money::percentChange('5000.00', '40000.00'));
        $this->assertSame('-60.0', Money::percentChange('-1200.00', '2000.00'));
        $this->assertSame('33.3', Money::percentChange('1.00', '3.00'));
        $this->assertSame('66.7', Money::percentChange('2.00', '3.00'), 'Half up.');
        $this->assertSame('150.0', Money::percentChange('300.00', '-200.00'), 'Divided by the absolute comparison amount.');
        $this->assertSame('0.0', Money::percentChange('-0.01', '100000.00'), 'No minus sign on a rounded zero.');
        $this->assertNull(Money::percentChange('10.00', '0.00'));
    }

    public function test_spreadsheet_text_never_runs_as_a_formula(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", ExportWriter::safeText('=HYPERLINK("x")'));
        $this->assertSame("'+91 98", ExportWriter::safeText('+91 98'));
        $this->assertSame("'-Rent", ExportWriter::safeText('-Rent'));
        $this->assertSame("'@sum", ExportWriter::safeText('@sum'));
        $this->assertSame('Groceries', ExportWriter::safeText('Groceries'));
        $this->assertSame('', ExportWriter::safeText(''));
    }
}
