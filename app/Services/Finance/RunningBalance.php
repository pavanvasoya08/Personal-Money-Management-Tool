<?php

namespace App\Services\Finance;

use App\Models\Transaction;
use App\Services\Obligations\Clock;
use App\Support\Money;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;

/**
 * NEW-001: the balance of one account after each transaction on a page of the Transactions list, newest first
 * (occurred_at, then id, as the list orders). The same rule as BalanceService::accountExpression: completed,
 * non-deleted entries on or after the opening date; income, refunds and obligation_in add with the account as
 * source, expenses and obligation_out take away, transfers move from source to destination. Display only.
 */
final class RunningBalance
{
    /**
     * @param  iterable<Transaction>  $rows  one page, newest first
     * @return array<string, string> transaction id => balance after it
     */
    public function after(string $userId, string $accountId, iterable $rows): array
    {
        $rows = collect($rows)->values();
        $account = DB::table('accounts')->where('id', $accountId)->where('user_id', $userId)->first(['opening_balance', 'opening_balance_date']);
        if ($account === null || $rows->isEmpty()) {
            return [];
        }
        $from = UserTime::localDayStartUtc((string) $account->opening_balance_date, Clock::timezone($userId))->format('Y-m-d H:i:s');
        $top = $rows->first();
        $topAt = $top->occurred_at->format('Y-m-d H:i:s');

        $sum = DB::table('transactions as t')->where('t.user_id', $userId)->where('t.status', 'completed')->whereNull('t.deleted_at')
            ->where('t.occurred_at', '>=', $from)
            ->where(fn ($w) => $w->where('t.source_account_id', $accountId)->orWhere('t.destination_account_id', $accountId))
            ->where(fn ($w) => $w->where('t.occurred_at', '<', $topAt)->orWhere(fn ($e) => $e->where('t.occurred_at', $topAt)->where('t.id', '<=', $top->id)))
            ->selectRaw("COALESCE(SUM(CASE
                WHEN t.type IN ('income', 'refund', 'obligation_in') AND t.source_account_id = ? THEN t.amount
                WHEN t.type IN ('expense', 'obligation_out') AND t.source_account_id = ? THEN -t.amount
                WHEN t.type = 'transfer' AND t.destination_account_id = ? THEN t.amount
                WHEN t.type = 'transfer' AND t.source_account_id = ? THEN -t.amount
                ELSE 0 END), 0) AS s", [$accountId, $accountId, $accountId, $accountId])->value('s');

        $balance = Money::add(Money::normalize((string) $account->opening_balance), Money::normalize((string) $sum));
        $out = [];
        foreach ($rows as $t) {
            $out[(string) $t->id] = $balance;
            $balance = Money::subtract($balance, self::effect($t, $accountId, $from));
        }

        return $out;
    }

    /** What one entry did to the account (BalanceService's CASE). */
    public static function effect(Transaction $t, string $accountId, string $fromUtc): string
    {
        if ($t->status->value !== 'completed' || $t->trashed() || $t->occurred_at->format('Y-m-d H:i:s') < $fromUtc) {
            return '0.00';
        }
        $amount = Money::normalize((string) $t->amount);

        return match (true) {
            in_array($t->type->value, ['income', 'refund', 'obligation_in'], true) && $t->source_account_id === $accountId => $amount,
            in_array($t->type->value, ['expense', 'obligation_out'], true) && $t->source_account_id === $accountId => Money::negate($amount),
            $t->type->value === 'transfer' && $t->destination_account_id === $accountId => $amount,
            $t->type->value === 'transfer' && $t->source_account_id === $accountId => Money::negate($amount),
            default => '0.00',
        };
    }
}
