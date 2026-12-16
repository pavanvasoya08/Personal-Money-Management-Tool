<?php

namespace Tests\Unit\Reporting;

use App\Services\Finance\FinanceRuleViolation;
use App\Services\Simulator\WhatIfSimulator;
use PHPUnit\Framework\TestCase;

/**
 * What If projection rules (Financial Calculation Rules, "What If simulator"): pure arithmetic on a fixed
 * baseline modelled on the rules' reference month (home loan ₹5,00,000 at 9% for 60 months, EMI ₹10,379.18).
 */
class SimulatorRulesTest extends TestCase
{
    private function baseline(): array
    {
        return [
            'taken_on' => '2027-04-15', 'months' => ['2027-01-01', '2027-03-31'],
            'income' => '90000.00', 'expense' => '50000.00', 'interest_and_fees' => '3750.00', 'expense_by_category' => [],
            'cash' => '100000.00', 'assets' => '105000.00', 'liabilities' => '500000.00', 'net_worth' => '-395000.00',
            'emis' => [['reference' => 'EMI-000001', 'name' => 'Home loan', 'card' => false, 'rate' => '9.000', 'emi' => '10379.18', 'outstanding' => '500000.00', 'installments_left' => 60]],
            'goals' => [['reference' => 'GOL-000001', 'name' => 'Trip', 'target' => '50000.00', 'saved' => '20000.00', 'monthly' => '5000.00']],
        ];
    }

    public function test_the_current_path_follows_the_emi_schedule_and_savings(): void
    {
        $p = WhatIfSimulator::project($this->baseline(), WhatIfSimulator::neutral(12));
        $m1 = $p['months'][0];

        // Installment 1 of the rules example: interest 3,750.00, principal 6,629.18. Other expenses 46,250.00.
        $this->assertSame(['May 2027', '46250.00', '3750.00', '10379.18'], [$m1['label'], $m1['expense'], $m1['interest'], $m1['emi_paid']]);
        $this->assertSame('40000.00', $m1['savings'], '90,000 − 46,250 − 3,750 interest.');
        $this->assertSame('133370.82', $m1['cash'], '1,00,000 + 90,000 − 46,250 − 10,379.18.');
        $this->assertSame('493370.82', $m1['liabilities']);
        $this->assertSame('-355000.00', $m1['net_worth'], 'Principal moves cash to debt: net worth changes by savings only.');
        $this->assertSame('Oct 2027', $p['goals'][0]['reached'], '20,000 + 5,000 a month reaches 50,000 in month 6.');
        $this->assertNull($p['emis'][0]['closes'], 'Not paid off within 12 months.');
        $this->assertSame(WhatIfSimulator::project($this->baseline(), WhatIfSimulator::neutral(12)), $p, 'Same inputs, same results.');
    }

    public function test_income_and_expense_assumptions(): void
    {
        $base = $this->baseline();
        $a = WhatIfSimulator::assumptions(['months' => '12', 'income_extra' => '25000', 'expense_extra' => '-10000'], $base);
        $this->assertSame('75000.00', WhatIfSimulator::project($base, $a)['months'][0]['savings'], 'Scenario L: +25,000 income, −10,000 expenses.');

        $b = WhatIfSimulator::assumptions(['months' => '12', 'income_pct' => '-15', 'expense_pct' => '10'], $base);
        $m1 = WhatIfSimulator::project($base, $b)['months'][0];
        $this->assertSame(['76500.00', '50875.00'], [$m1['income'], $m1['expense']], '90,000 − 15% and 46,250 + 10%.');
        $this->assertSame('21875.00', $m1['savings'], '76,500 − 50,875 − 3,750 interest.');
    }

    public function test_a_prepayment_regenerates_the_schedule(): void
    {
        $base = $this->baseline();
        $neutral = WhatIfSimulator::project($base, WhatIfSimulator::neutral(60));
        $keepEmi = WhatIfSimulator::project($base, WhatIfSimulator::assumptions(['months' => '60', 'prepay_emi' => 'EMI-000001', 'prepay_amount' => '100000', 'prepay_month' => '1', 'prepay_mode' => 'keep_emi'], $base));
        $keepTenure = WhatIfSimulator::project($base, WhatIfSimulator::assumptions(['months' => '60', 'prepay_emi' => 'EMI-000001', 'prepay_amount' => '100000', 'prepay_month' => '1', 'prepay_mode' => 'keep_tenure'], $base));

        $this->assertSame(60, $neutral['emis'][0]['closes_month']);
        $this->assertLessThan(60, $keepEmi['emis'][0]['closes_month'], 'Keeping the EMI finishes sooner.');
        $this->assertSame(60, $keepTenure['emis'][0]['closes_month'], 'Keeping the tenure finishes on time…');
        $this->assertLessThan((float) '10379.18', (float) $keepTenure['months'][1]['emi_paid'], '…with a lower EMI.');
        $this->assertSame($neutral['months'][0]['net_worth'], $keepEmi['months'][0]['net_worth'], 'A prepayment moves cash to debt: no change in its month.');
        $this->assertSame('100000.00', $keepEmi['months'][0]['prepaid']);
        $this->assertLessThan((float) $neutral['totals']['interest'], (float) $keepEmi['totals']['interest']);
        $this->assertGreaterThan((float) $neutral['final']['net_worth'], (float) $keepEmi['final']['net_worth'], 'Less interest, higher net worth.');
    }

    public function test_goal_money_is_earmarked_and_assumptions_are_validated(): void
    {
        $base = $this->baseline();
        $extra = WhatIfSimulator::project($base, WhatIfSimulator::assumptions(['months' => '12', 'goal' => 'GOL-000001', 'goal_extra' => '5000'], $base));
        $neutral = WhatIfSimulator::project($base, WhatIfSimulator::neutral(12));
        $this->assertSame('Jul 2027', $extra['goals'][0]['reached'], '20,000 + 10,000 a month reaches 50,000 in month 3.');
        $this->assertSame($neutral['final'], $extra['final'], 'Goal money is set aside: cash and net worth do not change.');

        foreach ([['income_pct' => '12.55'], ['expense_pct' => '-101'], ['months' => '61'], ['prepay_emi' => 'EMI-999999'], ['goal' => 'GOL-123'], ['income_extra' => 'abc']] as $bad) {
            try {
                WhatIfSimulator::assumptions($bad + ['months' => '12'], $base);
                $this->fail('Accepted '.json_encode($bad));
            } catch (FinanceRuleViolation $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
