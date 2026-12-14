<?php

namespace App\Services\Obligations;

use App\Models\Emi;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Figures for an EMI plan and its installments (Financial Calculation Rules, EMI; Schema, emis and
 * emi_installments), worked out from the linked transactions:
 *
 * - an installment's paid amount is the principal and interest applied to it; fee parts (late fees, GST) are
 *   counted as expense but never raise or settle the amount due
 * - installment status: paid, partially_paid, overdue (past due, nothing paid), due (due within the reminder lead
 *   time), upcoming; waived after a foreclosure
 * - outstanding principal = principal − every principal part (installments, prepayments, foreclosure)
 * - plan status: draft until its principal arrived (a to_account disbursement, or to_seller purchases adding up to
 *   the principal), foreclosed after a foreclosure, closed when nothing is left, otherwise active
 * - a card EMI's outstanding principal is tracking only (the card outstanding already holds that debt)
 */
final class EmiLedger
{
    public static function installmentStatus(string $amountDue, string $paid, string $dueDate, string $today, int $leadDays, bool $waived): string
    {
        return match (true) {
            Money::compare($paid, $amountDue) >= 0 => 'paid',
            $waived => 'waived',
            Money::compare($paid, '0') > 0 => 'partially_paid',
            $dueDate < $today => 'overdue',
            $dueDate <= Clock::addDays($today, $leadDays) => 'due',
            default => 'upcoming',
        };
    }

    /** Recalculate every installment and the plan (inside the database transaction). */
    public static function refresh(string $emiId): void
    {
        $emi = Emi::withTrashed()->whereKey($emiId)->lockForUpdate()->first();
        if ($emi === null) {
            return;
        }
        $userId = (string) $emi->user_id;
        $today = Clock::today($userId);
        $lead = Clock::reminderTiming($userId)['lead'];
        $foreclosed = ObligationLinks::live($userId)->where('op.emi_id', $emiId)->where('op.purpose', 'settlement')->exists();

        $paidByInstallment = ObligationLinks::live($userId)->whereNotNull('op.emi_installment_id')
            ->join('emi_installments as i', 'i.id', '=', 'op.emi_installment_id')->where('i.emi_id', $emiId)
            ->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)
            ->groupBy('op.emi_installment_id')->selectRaw('op.emi_installment_id AS id, SUM(op.principal_part + op.interest_part) AS paid')
            ->pluck('paid', 'id')->all();

        $now = now('UTC');
        foreach (DB::table('emi_installments')->where('emi_id', $emiId)->whereNull('deleted_at')->get(['id', 'amount_due', 'due_date', 'status', 'amount_paid']) as $row) {
            $paid = Money::normalize((string) ($paidByInstallment[$row->id] ?? '0'));
            $status = self::installmentStatus((string) $row->amount_due, $paid, (string) $row->due_date, $today, $lead, $foreclosed);
            if ($status !== $row->status || Money::compare($paid, (string) $row->amount_paid) !== 0) {
                DB::table('emi_installments')->where('id', $row->id)->update(['amount_paid' => $paid, 'status' => $status, 'updated_at' => $now]);
            }
        }

        $principalPaid = ObligationLinks::live($userId)->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)
            ->where(fn ($q) => $q->where('op.emi_id', $emiId)->orWhereIn('op.emi_installment_id', DB::table('emi_installments')->where('emi_id', $emiId)->select('id')))
            ->sum('op.principal_part');
        $outstanding = Money::subtract((string) $emi->principal, Money::normalize((string) $principalPaid));
        if (Money::compare($outstanding, '0') < 0) {
            $outstanding = '0.00';
        }

        $status = match (true) {
            ! self::principalArrived($emi) => 'draft',
            $foreclosed => 'foreclosed',
            Money::compare($outstanding, '0') === 0 && ! DB::table('emi_installments')->where('emi_id', $emiId)->whereNull('deleted_at')->whereNotIn('status', ['paid', 'waived'])->exists() => 'closed',
            default => 'active',
        };
        DB::table('emis')->where('id', $emiId)->update(['outstanding_principal' => $outstanding, 'status' => $status, 'updated_at' => $now]);
    }

    /** True once the plan's money has arrived (to_account disbursement, to_seller purchases, or a card EMI). */
    public static function principalArrived(Emi $emi): bool
    {
        $userId = (string) $emi->user_id;

        return match ($emi->disbursement_mode) {
            'to_account' => ObligationLinks::live($userId)->where('op.emi_id', $emi->getKey())->where('op.purpose', 'disbursement')->exists(),
            'to_seller' => Money::compare(Money::normalize((string) DB::table('transactions')->where('user_id', $userId)->where('funding_emi_id', $emi->getKey())
                ->whereNull('deleted_at')->where('status', 'completed')->sum('amount')), (string) $emi->principal) === 0,
            default => true,
        };
    }

    /** @return array<string, mixed> */
    public static function figures(Emi $emi): array
    {
        $userId = (string) $emi->user_id;
        $rows = DB::table('emi_installments')->where('emi_id', $emi->getKey())->whereNull('deleted_at')->get(['amount_due', 'amount_paid', 'status', 'due_date', 'interest_component']);
        $remaining = '0.00';
        $paidCount = 0;
        $left = 0;
        $next = null;
        foreach ($rows as $r) {
            if ($r->status === 'paid') {
                $paidCount++;
            }
            if (! in_array($r->status, ['paid', 'waived'], true)) {
                $left++;
                $remaining = Money::add($remaining, Money::subtract((string) $r->amount_due, (string) $r->amount_paid));
                $next = $next === null || (string) $r->due_date < $next ? (string) $r->due_date : $next;
            }
        }
        $all = ObligationLinks::live($userId)->whereIn('op.purpose', ObligationLinks::PAID_PURPOSES)
            ->where(fn ($q) => $q->where('op.emi_id', $emi->getKey())->orWhereIn('op.emi_installment_id', DB::table('emi_installments')->where('emi_id', $emi->getKey())->select('id')))
            ->selectRaw('COALESCE(SUM(op.amount_applied),0) a, COALESCE(SUM(op.interest_part),0) i, COALESCE(SUM(op.fee_part),0) f, COALESCE(SUM(op.principal_part),0) p')->first();

        return [
            'principal' => Money::normalize((string) $emi->principal),
            'outstanding_principal' => Money::normalize((string) $emi->outstanding_principal),
            'remaining_emi' => $remaining,
            'paid_installments' => $paidCount,
            'remaining_installments' => $left,
            'total_installments' => $rows->count(),
            'paid_total' => Money::normalize((string) $all->a),
            'principal_paid' => Money::normalize((string) $all->p),
            'interest_paid' => Money::normalize((string) $all->i),
            'fees_paid' => Money::normalize((string) $all->f),
            'next_due' => $next,
            'progress' => Money::percentOfDecimal(Money::subtract((string) $emi->principal, (string) $emi->outstanding_principal), (string) $emi->principal),
        ];
    }
}
