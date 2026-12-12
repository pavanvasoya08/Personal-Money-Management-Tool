<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\ObligationProgress;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/** Partial payments (MRD Part 15; Financial Calculation Rules T-16 to T-18, T-23): the shared calculator. */
class ObligationProgressTest extends TestCase
{
    public function test_total_paid_remaining_and_status(): void
    {
        $this->assertSame(['amount_due' => '20000.00', 'total_paid' => '8000.00', 'remaining' => '12000.00', 'status' => 'partially_paid', 'overdue' => false],
            ObligationProgress::of('20000.00', ['8000.00']));
        // T-17: total paid is the sum of payments, never the amount due added again.
        $this->assertSame('8000.00', ObligationProgress::of('20000.00', ['8000.00'])['total_paid']);
        $this->assertSame('paid', ObligationProgress::of('12500.00', ['8000.00', '4500.00'])['status']);
        $this->assertSame('open', ObligationProgress::of('500.00', [], new DateTimeImmutable('2027-02-06'), new DateTimeImmutable('2027-02-06'))['status']);
    }

    public function test_past_due_is_overdue_and_a_partial_payment_is_still_flagged(): void
    {
        $due = new DateTimeImmutable('2027-02-06');
        $after = new DateTimeImmutable('2027-02-07');
        $this->assertSame(['overdue', true], array_values(array_intersect_key(ObligationProgress::of('10379.18', [], $due, $after), array_flip(['status', 'overdue']))));
        $this->assertSame(['partially_paid', true], array_values(array_intersect_key(ObligationProgress::of('10379.18', ['6000.00'], $due, $after), array_flip(['status', 'overdue']))));
        $this->assertFalse(ObligationProgress::of('10379.18', ['10379.18'], $due, $after)['overdue']);
    }

    public function test_t18_a_payment_above_what_is_owed_is_refused(): void
    {
        ObligationProgress::assertFits('12000.00', [], '12000.00');
        $this->expectException(FinanceRuleViolation::class);
        ObligationProgress::assertFits('12000.00', [], '13000.00');
    }

    public function test_t23_interest_first_then_principal(): void
    {
        $this->assertSame(['interest' => '3700.28', 'principal' => '2299.72'], ObligationProgress::allocate('6000.00', '3700.28'));
        $this->assertSame(['interest' => '100.00', 'principal' => '0.00'], ObligationProgress::allocate('100.00', '3700.28'));
    }
}
