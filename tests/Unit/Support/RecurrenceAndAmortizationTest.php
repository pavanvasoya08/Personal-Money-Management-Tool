<?php

namespace Tests\Unit\Support;

use App\Services\Obligations\SubscriptionLedger;
use App\Support\Amortization;
use App\Support\Money;
use App\Support\Recurrence;
use PHPUnit\Framework\TestCase;

/** The Phase 9 schedule and EMI arithmetic against the Financial Calculation Rules examples. */
class RecurrenceAndAmortizationTest extends TestCase
{
    public function test_month_end_anchors_keep_their_day_across_short_months_and_leap_years(): void
    {
        $dates = array_map(fn ($k) => Recurrence::nth('2027-01-31', 'monthly', 1, $k), range(0, 4));
        $this->assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'], $dates);
        $this->assertSame('2028-02-29', Recurrence::nth('2028-01-31', 'monthly', 1, 1));
        $this->assertSame(['2028-02-29', '2029-02-28', '2032-02-29'], [Recurrence::nth('2028-02-29', 'yearly', 1, 0), Recurrence::nth('2028-02-29', 'yearly', 1, 1), Recurrence::nth('2028-02-29', 'yearly', 1, 4)]);
        $this->assertSame('2026-07-31', Recurrence::nth('2026-01-31', 'half_yearly', 1, 1));
        $this->assertSame('2026-04-30', Recurrence::nth('2026-01-31', 'quarterly', 1, 1));
    }

    public function test_daily_weekly_custom_and_intervals(): void
    {
        $this->assertSame('2027-01-03', Recurrence::nth('2026-12-14', 'daily', 1, 20));
        $this->assertSame(['2026-05-15', '2026-05-29', '2026-06-12', '2026-06-26'], Recurrence::between('2026-05-01', 'weekly', 2, '2026-05-10', '2026-06-30'));
        $this->assertSame('2026-07-30', Recurrence::onOrAfter('2026-05-01', 'custom_days', 45, '2026-07-01'));
        $this->assertSame('2026-03-31', Recurrence::after('2026-01-31', 'monthly', 1, '2026-02-28'));
        $this->assertTrue(Recurrence::isOn('2026-01-31', 'quarterly', 1, '2026-04-30'));
        $this->assertFalse(Recurrence::isOn('2026-01-31', 'quarterly', 1, '2026-04-29'));
        $this->assertSame('2026-01-31', Recurrence::onOrAfter('2026-01-31', 'monthly', 1, '2025-12-01'));
    }

    public function test_emi_schedule_matches_the_rules_example(): void
    {
        $plan = Amortization::forTenure('500000.00', '9', 60);
        $this->assertSame('10379.18', $plan['emi']);
        $this->assertSame(['principal' => '6629.18', 'interest' => '3750.00', 'amount' => '10379.18'], $plan['rows'][0]);
        $this->assertSame(['principal' => '6678.90', 'interest' => '3700.28', 'amount' => '10379.18'], $plan['rows'][1]);
        $this->assertSame(['principal' => '10301.71', 'interest' => '77.26', 'amount' => '10378.97'], $plan['rows'][59]);
        $interest = array_reduce($plan['rows'], fn ($sum, $r) => Money::add($sum, $r['interest']), '0.00');
        $this->assertSame('122750.59', $interest);
        $this->assertSame('14701.30', Amortization::emi('700000.00', '9.5', 60), 'D-07 car example');
    }

    public function test_prepayment_choices_card_emi_and_no_cost_emi(): void
    {
        $keepEmi = Amortization::schedule('443370.82', '9', '10379.18');
        $this->assertCount(52, $keepEmi);
        $this->assertSame('7160.14', end($keepEmi)['amount']);
        $this->assertSame('9327.31', Amortization::emi('443370.82', '9', 59));

        $card = Amortization::forTenure('60000.00', '15', 6)['rows'];
        $this->assertSame(['750.00', '628.85', '506.18', '381.99', '256.24', '128.91'], array_column($card, 'interest'));
        $this->assertSame(['9692.03', '9813.18', '9935.85', '10060.04', '10185.79', '10313.11'], array_column($card, 'principal'));

        $this->assertSame(['3333.33', '3333.33', '3333.34'], array_column(Amortization::forTenure('10000.00', '0', 3)['rows'], 'principal'));
    }

    public function test_simple_interest_and_subscription_monthly_cost(): void
    {
        $this->assertSame('5950.68', Amortization::simpleInterest('100000.00', '12', 181));
        $this->assertSame('811.50', Money::add(SubscriptionLedger::monthlyCost('649.00', 'monthly', null), SubscriptionLedger::monthlyCost('1950.00', 'yearly', null)));
        $this->assertSame('433.33', SubscriptionLedger::monthlyCost('100.00', 'weekly', null));
        $this->assertSame('202.92', SubscriptionLedger::monthlyCost('300.00', 'custom_days', 45));
    }
}
