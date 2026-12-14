<?php

namespace App\Services\Obligations;

use App\Models\Subscription;
use App\Support\Money;
use App\Support\Recurrence;
use Illuminate\Support\Facades\DB;

/**
 * Subscription charges and the renewal date (Financial Calculation Rules, Subscriptions; Schema,
 * subscription_charges):
 *
 * - a charge is one billing cycle: period_start is its renewal (payment due) date, period_end the day before the
 *   next one; amount_due is copied from the subscription when the cycle opens, so a later price change only
 *   affects later charges
 * - paying a charge is an ordinary expense linked to it (charge_payment); the subscription and the charge hold
 *   no money. Charge status: paid, partially_paid, overdue (past its date, nothing paid), due, or skipped by
 *   the user
 * - next_renewal_date moves forward one cycle only when the charge is paid in full or skipped; while a charge
 *   is still open it stays on that charge's date. Cycles are counted from the first charge's date, so a
 *   month-end date keeps its day (31 Jan → 28 Feb → 31 Mar)
 */
final class SubscriptionLedger
{
    public const OPEN = ['due', 'overdue', 'partially_paid'];

    public static function every(object $subscription): int
    {
        return $subscription->billing_cycle === 'custom_days' ? max(1, (int) $subscription->cycle_days) : 1;
    }

    /** The date the cycle after $periodStart begins. */
    public static function nextCycle(Subscription $subscription, string $periodStart): string
    {
        $first = DB::table('subscription_charges')->where('subscription_id', $subscription->getKey())->min('period_start');
        $anchor = $first && Recurrence::isOn((string) $first, $subscription->billing_cycle, self::every($subscription), $periodStart) ? (string) $first : $periodStart;

        return Recurrence::after($anchor, $subscription->billing_cycle, self::every($subscription), $periodStart);
    }

    public static function chargeStatus(string $amountDue, string $paid, string $periodStart, string $today, bool $skipped): string
    {
        return match (true) {
            Money::compare($paid, $amountDue) >= 0 => 'paid',
            Money::compare($paid, '0') > 0 => 'partially_paid',
            $skipped => 'skipped',
            $periodStart < $today => 'overdue',
            default => 'due',
        };
    }

    /** Recalculate one charge and then its subscription's renewal date (inside the database transaction). */
    public static function refreshCharge(string $chargeId): void
    {
        $charge = DB::table('subscription_charges')->where('id', $chargeId)->lockForUpdate()->first();
        if ($charge === null) {
            return;
        }
        $paid = ObligationLinks::paid((string) $charge->user_id, 'subscription_charge_id', $chargeId)['applied'];
        $status = self::chargeStatus((string) $charge->amount_due, $paid, (string) $charge->period_start, Clock::today((string) $charge->user_id), $charge->status === 'skipped');
        DB::table('subscription_charges')->where('id', $chargeId)->update(['amount_paid' => $paid, 'status' => $status, 'updated_at' => now('UTC')]);
        self::refreshRenewal((string) $charge->subscription_id);
    }

    /** Keep next_renewal_date on the earliest open charge, or one cycle after the latest closed charge. */
    public static function refreshRenewal(string $subscriptionId): void
    {
        $subscription = Subscription::withTrashed()->whereKey($subscriptionId)->lockForUpdate()->first();
        if ($subscription === null) {
            return;
        }
        $charges = DB::table('subscription_charges')->where('subscription_id', $subscriptionId)->whereNull('deleted_at');
        $open = (clone $charges)->whereIn('status', self::OPEN)->min('period_start');
        $current = $subscription->next_renewal_date->format('Y-m-d');
        if ($open !== null) {
            $next = (string) $open;
        } else {
            $latest = (clone $charges)->orderByDesc('period_start')->first(['period_start', 'period_end']);
            $next = $latest !== null && $current <= (string) $latest->period_end ? Clock::addDays((string) $latest->period_end, 1) : $current;
        }
        if ($next !== $current) {
            DB::table('subscriptions')->where('id', $subscriptionId)->update(['next_renewal_date' => $next, 'updated_at' => now('UTC')]);
        }
    }

    /**
     * Monthly cost estimate (Financial Calculation Rules: weekly 52 ÷ 12; monthly 1; quarterly 1 ÷ 3; half-yearly
     * 1 ÷ 6; yearly 1 ÷ 12; custom 30.4375 ÷ cycle days). An estimate only; never added to expenses.
     */
    public static function monthlyCost(string $amount, string $cycle, ?int $cycleDays): string
    {
        $paise = Money::paise($amount);
        [$num, $den] = match ($cycle) {
            'weekly' => [52, 12],
            'monthly' => [1, 1],
            'quarterly' => [1, 3],
            'half_yearly' => [1, 6],
            'yearly' => [1, 12],
            default => [304375, 10000 * max(1, (int) $cycleDays)],
        };

        return Money::fromPaise(intdiv($paise * $num * 2 + $den, $den * 2));
    }
}
