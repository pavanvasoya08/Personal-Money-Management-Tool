<?php

namespace App\Services\Finance;

use App\Support\Money;
use DateTimeInterface;

/**
 * Partial payments (MRD Part 15; Financial Calculation Rules, "Outstanding and status"): the shared calculation
 * every obligation uses — loans, EMI installments and subscription charges — once their Phase 9 modules record
 * payments through obligation_payments. Pure arithmetic on decimal strings (integer paise), no database access.
 *
 * - total paid = sum of the payments applied; remaining = amount due − total paid
 * - a payment can't take total paid above the amount due (the form caps it at the remaining amount)
 * - status: open (nothing paid, not yet due), overdue (nothing paid, past due), partially_paid (some paid; also
 *   flagged overdue when past due), paid (all paid)
 * - a partial payment is applied to interest first, then principal, unless the user enters the split from the
 *   lender's statement
 */
final class ObligationProgress
{
    /**
     * @param  list<string>  $payments  amounts applied (deleted payments already left out)
     * @return array{amount_due: string, total_paid: string, remaining: string, status: string, overdue: bool}
     */
    public static function of(string $amountDue, array $payments, ?DateTimeInterface $dueDate = null, ?DateTimeInterface $today = null): array
    {
        $paid = array_reduce($payments, fn (string $sum, string $p) => Money::add($sum, $p), '0.00');
        $remaining = Money::subtract($amountDue, $paid);
        $pastDue = $dueDate !== null && $today !== null && $today->format('Y-m-d') > $dueDate->format('Y-m-d');
        $settled = Money::compare($remaining, '0') <= 0;

        $status = match (true) {
            $settled => 'paid',
            Money::compare($paid, '0') > 0 => 'partially_paid',
            $pastDue => 'overdue',
            default => 'open',
        };

        return [
            'amount_due' => Money::normalize($amountDue),
            'total_paid' => $paid,
            'remaining' => Money::compare($remaining, '0') < 0 ? '0.00' : $remaining,
            'status' => $status,
            'overdue' => ! $settled && $pastDue,
        ];
    }

    /** Refuses a payment above what is still owed (the payment form's cap). */
    public static function assertFits(string $amountDue, array $payments, string $payment): void
    {
        $remaining = self::of($amountDue, $payments)['remaining'];
        if (Money::compare($payment, $remaining) > 0) {
            throw new FinanceRuleViolation('This is more than what is still owed ('.Money::format($remaining).'). Record any extra money as a separate transaction.', 'amount');
        }
    }

    /**
     * Interest first, then principal (any fee part is entered by the user, never assumed).
     *
     * @return array{interest: string, principal: string}
     */
    public static function allocate(string $payment, string $interestStillDue): array
    {
        $interest = Money::compare($payment, $interestStillDue) < 0 ? Money::normalize($payment) : Money::normalize($interestStillDue);
        if (Money::compare($interest, '0') < 0) {
            $interest = '0.00';
        }

        return ['interest' => $interest, 'principal' => Money::subtract($payment, $interest)];
    }
}
