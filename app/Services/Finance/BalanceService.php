<?php

namespace App\Services\Finance;

use App\Support\UserTime;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The single place account balances and card outstanding amounts are calculated (Financial Calculation
 * Rules, "Account, cash and card balances"). The transactions table is the source of truth;
 * accounts.current_balance and cards.current_outstanding are caches recalculated from scratch, inside the
 * same database transaction, after every change that touches them. Recalculating from scratch makes a
 * repeated call harmless (no double update), and the row locks taken by lock() serialise concurrent writers.
 *
 * Only completed, non-deleted transactions on or after the opening date count.
 *
 *   account balance  = opening_balance
 *                      + income, refund, obligation_in with source A + transfers with destination A
 *                      − expense, obligation_out with source A − transfers with source A
 *   card outstanding = opening_outstanding + expenses charged to C + obligation_out from C − refunds to C
 *                      − transfers paying C (prepaid cards store the negative of the available balance, so one
 *                      formula serves both). A card EMI installment, prepayment or foreclosure adds only its
 *                      interest and fee parts: its principal was charged in full with the purchase (Phase 9).
 *   An expense funded by an EMI plan (D-07) or a write-off (D-09) has no account or card, so it moves nothing.
 */
final class BalanceService
{
    /**
     * Lock the account and card rows a change will touch (call first, inside the transaction). Sorted, so two
     * writers always lock in the same order and cannot deadlock each other.
     *
     * @param  list<string|null>  $accountIds
     * @param  list<string|null>  $cardIds
     */
    public function lock(array $accountIds, array $cardIds): void
    {
        $this->assertInTransaction();
        foreach (['accounts' => $accountIds, 'cards' => $cardIds] as $table => $ids) {
            $ids = $this->ids($ids);
            if ($ids !== []) {
                DB::table($table)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            }
        }
    }

    /**
     * @param  list<string|null>  $accountIds
     * @param  list<string|null>  $cardIds
     */
    public function recalculate(array $accountIds, array $cardIds = []): void
    {
        $this->assertInTransaction();
        foreach ($this->ids($accountIds) as $id) {
            $this->recalculateAccount($id);
        }
        foreach ($this->ids($cardIds) as $id) {
            $this->recalculateCard($id);
        }
    }

    /** Store the balance worked out from the transactions (the row is locked by lock(), so read-then-write is safe). */
    public function recalculateAccount(string $accountId): void
    {
        $this->assertInTransaction();
        $expected = $this->expectedAccountBalance($accountId);
        if ($expected !== null) {
            DB::table('accounts')->where('id', $accountId)->update(['current_balance' => $expected]);
        }
    }

    public function recalculateCard(string $cardId): void
    {
        $this->assertInTransaction();
        $expected = $this->expectedCardOutstanding($cardId);
        if ($expected !== null) {
            DB::table('cards')->where('id', $cardId)->update(['current_outstanding' => $expected]);
        }
    }

    /**
     * The balance as it should be, straight from the transactions (used by the nightly check). Decimal string.
     * With $untilUtc (exclusive, 'Y-m-d H:i:s' UTC) the same formula gives the balance as it stood just before
     * that moment — the reports' "as of" figures (Phase 11), so there is still one balance formula.
     */
    public function expectedAccountBalance(string $accountId, ?string $untilUtc = null): ?string
    {
        [$sql, $bindings] = $this->accountExpression($accountId, $untilUtc);

        return $sql === null ? null : (string) DB::selectOne("SELECT ({$sql}) AS v", $bindings)->v;
    }

    public function expectedCardOutstanding(string $cardId, ?string $untilUtc = null): ?string
    {
        [$sql, $bindings] = $this->cardExpression($cardId, $untilUtc);

        return $sql === null ? null : (string) DB::selectOne("SELECT ({$sql}) AS v", $bindings)->v;
    }

    /** @return array{0: ?string, 1: list<mixed>} */
    private function accountExpression(string $accountId, ?string $untilUtc = null): array
    {
        $account = DB::table('accounts')->where('id', $accountId)->first(['user_id', 'opening_balance', 'opening_balance_date']);
        if ($account === null) {
            return [null, []];
        }
        $from = UserTime::localDayStartUtc((string) $account->opening_balance_date, $this->timezoneOf($account->user_id))->format('Y-m-d H:i:s');

        $sql = "SELECT a2.opening_balance + COALESCE((
                SELECT SUM(CASE
                    WHEN t.type IN ('income', 'refund', 'obligation_in') AND t.source_account_id = ? THEN t.amount
                    WHEN t.type IN ('expense', 'obligation_out') AND t.source_account_id = ? THEN -t.amount
                    WHEN t.type = 'transfer' AND t.destination_account_id = ? THEN t.amount
                    WHEN t.type = 'transfer' AND t.source_account_id = ? THEN -t.amount
                    ELSE 0 END)
                FROM transactions t
                WHERE t.user_id = ? AND t.status = 'completed' AND t.deleted_at IS NULL AND t.occurred_at >= ?".($untilUtc !== null ? ' AND t.occurred_at < ?' : '').'
                  AND (t.source_account_id = ? OR t.destination_account_id = ?)
            ), 0) FROM accounts a2 WHERE a2.id = ?';

        return [$sql, [$accountId, $accountId, $accountId, $accountId, $account->user_id, $from, ...($untilUtc !== null ? [$untilUtc] : []), $accountId, $accountId, $accountId]];
    }

    /** @return array{0: ?string, 1: list<mixed>} */
    private function cardExpression(string $cardId, ?string $untilUtc = null): array
    {
        $card = DB::table('cards')->where('id', $cardId)->first(['user_id', 'opening_outstanding_date']);
        if ($card === null) {
            return [null, []];
        }
        $from = $card->opening_outstanding_date
            ? UserTime::localDayStartUtc((string) $card->opening_outstanding_date, $this->timezoneOf($card->user_id))->format('Y-m-d H:i:s')
            : '1000-01-01 00:00:00';

        $sql = "SELECT c2.opening_outstanding + COALESCE((
                SELECT SUM(CASE
                    WHEN t.type = 'expense' AND t.source_card_id = ? THEN t.amount
                    WHEN t.type = 'obligation_out' AND t.source_card_id = ? THEN t.amount - COALESCE((
                        SELECT SUM(op.principal_part) FROM obligation_payments op
                        LEFT JOIN emi_installments i ON i.id = op.emi_installment_id
                        JOIN emis e ON e.id = COALESCE(op.emi_id, i.emi_id)
                        WHERE op.transaction_id = t.id AND op.user_id = t.user_id AND op.deleted_at IS NULL AND e.source = 'card_emi'), 0)
                    WHEN t.type = 'refund' AND t.source_card_id = ? THEN -t.amount
                    WHEN t.type = 'transfer' AND t.destination_card_id = ? THEN -t.amount
                    ELSE 0 END)
                FROM transactions t
                WHERE t.user_id = ? AND t.status = 'completed' AND t.deleted_at IS NULL AND t.occurred_at >= ?".($untilUtc !== null ? ' AND t.occurred_at < ?' : '').'
                  AND (t.source_card_id = ? OR t.destination_card_id = ?)
            ), 0) FROM cards c2 WHERE c2.id = ?';

        return [$sql, [$cardId, $cardId, $cardId, $cardId, $card->user_id, $from, ...($untilUtc !== null ? [$untilUtc] : []), $cardId, $cardId, $cardId]];
    }

    private function timezoneOf(string $userId): string
    {
        return (string) (DB::table('user_settings')->where('user_id', $userId)->value('timezone') ?: config('pmm.default_user_timezone'));
    }

    /** @param  list<string|null>  $ids @return list<string> */
    private function ids(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && $id !== '')));
        sort($ids);

        return $ids;
    }

    private function assertInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Balances are locked and recalculated only inside a database transaction.');
        }
    }
}
