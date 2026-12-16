<?php

namespace App\Services\Obligations;

use App\Models\Loan;
use App\Support\Amortization;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Figures for money lent and borrowed (Financial Calculation Rules, "Lending, borrowing, repayments and partial
 * payments"; D-09 write-offs), always worked out from the linked transactions:
 *
 * - amount due = principal + interest due. Interest due: none → 0; fixed_amount → the amount entered;
 *   simple → principal × rate ÷ 100 × days from the loan date to the due date ÷ 365. Simple interest without a
 *   due date has no figure in advance: each repayment's interest part is what the user enters.
 * - outstanding principal = principal − principal repaid; outstanding amount = amount due − principal and
 *   interest repaid (never below 0). The disbursement sets what is owed and is never counted as paid.
 * - status: written_off (a write-off entry exists), settled (nothing left), partially_settled (something
 *   repaid), open. "Overdue" is a flag: past the due date and not settled.
 */
final class LoanLedger
{
    /** @return array<string, mixed> */
    public static function figures(Loan $loan, ?string $today = null): array
    {
        $userId = (string) $loan->user_id;
        $paid = ObligationLinks::paid($userId, 'loan_id', (string) $loan->getKey());
        $interestKnown = $loan->interest_type !== 'simple' || $loan->due_date !== null;
        $interestDue = match ($loan->interest_type) {
            'fixed_amount' => Money::normalize((string) $loan->interest_fixed_amount),
            'simple' => $loan->due_date
                ? Amortization::simpleInterest((string) $loan->principal, (string) $loan->interest_rate_annual,
                    Clock::daysBetween(Clock::localDate($loan->occurred_at, $userId), $loan->due_date->format('Y-m-d')))
                : $paid['interest'],
            default => '0.00',
        };
        $amountDue = Money::add((string) $loan->principal, $interestDue);
        $outstandingPrincipal = self::floor(Money::subtract((string) $loan->principal, $paid['principal']));
        $interestLeft = self::floor(Money::subtract($interestDue, $paid['interest']));

        $writeOff = DB::table('transactions')->where('user_id', $userId)->where('write_off_loan_id', $loan->getKey())
            ->whereNull('deleted_at')->where('status', 'completed')->first(['reference', 'amount', 'occurred_at']);

        $outstanding = $writeOff ? '0.00' : Money::add($outstandingPrincipal, $interestLeft);
        $repaid = Money::add($paid['principal'], $paid['interest']);
        $status = match (true) {
            $writeOff !== null => 'written_off',
            Money::compare($outstandingPrincipal, '0') <= 0 && Money::compare($interestLeft, '0') <= 0 => 'settled',
            Money::compare($repaid, '0') > 0 => 'partially_settled',
            default => 'open',
        };
        $today ??= Clock::today($userId);

        return [
            'principal' => Money::normalize((string) $loan->principal),
            'interest_due' => $interestDue,
            'interest_known' => $interestKnown,
            'amount_due' => $amountDue,
            'principal_repaid' => $paid['principal'],
            'interest_repaid' => $paid['interest'],
            'fees' => $paid['fee'],
            'repaid' => $repaid,
            'outstanding_principal' => $writeOff ? '0.00' : $outstandingPrincipal,
            'interest_left' => $writeOff ? '0.00' : $interestLeft,
            'outstanding' => $outstanding,
            'status' => $status,
            'overdue' => ! in_array($status, ['settled', 'written_off'], true) && $loan->due_date !== null && $loan->due_date->format('Y-m-d') < $today,
            'write_off' => $writeOff,
            'progress' => Money::compare($amountDue, '0') > 0 ? Money::percentOfDecimal($repaid, $amountDue) : '0.0',
        ];
    }

    /** Store the cached outstanding amount and the status (call inside the database transaction). */
    public static function refresh(string $loanId): void
    {
        $loan = Loan::withTrashed()->whereKey($loanId)->lockForUpdate()->first();
        if ($loan === null) {
            return;
        }
        $f = self::figures($loan);
        DB::table('loans')->where('id', $loanId)->update(['outstanding_amount' => $f['outstanding'], 'status' => $f['status'], 'updated_at' => now('UTC')]);
    }

    private static function floor(string $amount): string
    {
        return Money::compare($amount, '0') < 0 ? '0.00' : $amount;
    }
}
