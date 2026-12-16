<?php

namespace App\Services\Obligations;

use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\BalanceService;
use App\Services\Finance\CorrectionHistory;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A loan or an EMI plan goes to the Recycle Bin, comes back and is deleted permanently together with its entries
 * (the money lent, borrowed or paid, its repayments, its write-off, its funded purchases) and their obligation
 * links, in one batch (Financial Calculation Rules, D-07: "deleting the plan moves the plan, its funded expenses
 * and its payments to the Recycle Bin together"). Balances are recalculated and every entry keeps its correction
 * history. Called inside the database transaction of the owner's delete, restore or permanent delete.
 */
final class ObligationRecycle
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly CorrectionHistory $corrections,
        private readonly FinanceHistory $history,
    ) {}

    /** @param  list<string>  $ids */
    public function move(User $actor, array $ids, string $batch): void
    {
        $rows = $this->rows($actor, $ids)->whereNull('deleted_at');
        $refunded = DB::table('transactions')->where('user_id', $actor->getKey())->whereIn('refund_of_transaction_id', $rows->pluck('id')->all())->whereNull('deleted_at')->exists();
        if ($refunded) {
            throw new FinanceRuleViolation('One of its purchases has a refund. Delete the refund first.');
        }
        $this->lock($rows);
        $now = now('UTC');
        $set = ['deleted_at' => $now, 'deleted_by' => $actor->getKey(), 'deletion_batch_id' => $batch, 'updated_at' => $now];
        $live = $rows->pluck('id')->all();
        DB::table('transactions')->whereIn('id', $live)->update($set);
        DB::table('obligation_payments')->where('user_id', $actor->getKey())->whereIn('transaction_id', $live)->whereNull('deleted_at')->update($set);
        DB::table('transaction_splits')->where('user_id', $actor->getKey())->whereIn('transaction_id', $live)->whereNull('deleted_at')->update($set);
        $this->recalculate($rows);
        foreach ($live as $id) {
            $this->corrections->event($actor, Transaction::withTrashed()->findOrFail($id), 'deleted');
        }
    }

    /** @param  list<string>  $ids */
    public function restore(User $actor, array $ids, string $batch): void
    {
        $rows = $this->rows($actor, $ids)->where('deletion_batch_id', $batch);
        foreach ($rows as $row) {
            foreach (['source_account_id' => 'accounts', 'destination_account_id' => 'accounts', 'source_card_id' => 'cards', 'destination_card_id' => 'cards', 'category_id' => 'categories'] as $column => $table) {
                if ($row->{$column} && DB::table($table)->where('id', $row->{$column})->whereNotNull('deleted_at')->exists()) {
                    throw new FinanceRuleViolation('Restore the '.rtrim($table, 's').' its entries use first.');
                }
            }
        }
        $this->lock($rows);
        $ids = $rows->pluck('id')->all();
        $set = ['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')];
        DB::table('transactions')->whereIn('id', $ids)->update($set);
        DB::table('obligation_payments')->where('user_id', $actor->getKey())->whereIn('transaction_id', $ids)->where('deletion_batch_id', $batch)->update($set);
        DB::table('transaction_splits')->where('user_id', $actor->getKey())->whereIn('transaction_id', $ids)->where('deletion_batch_id', $batch)->update($set);
        $this->recalculate($rows);
        foreach ($ids as $id) {
            $this->corrections->event($actor, Transaction::withTrashed()->findOrFail($id), 'restored');
        }
    }

    /** Permanently remove the entries (all of them, also ones deleted earlier on their own). @param  list<string>  $ids */
    public function purge(User $actor, array $ids): void
    {
        if (DB::table('transactions')->where('user_id', $actor->getKey())->whereIn('refund_of_transaction_id', $ids)->exists()) {
            throw new FinanceRuleViolation('One of its purchases still has a refund (also in the Recycle Bin). Delete the refund permanently first.');
        }
        foreach ($this->rows($actor, $ids) as $row) {
            if ($row->deleted_at === null) {
                throw new FinanceRuleViolation('Its entries must be in the Recycle Bin first.');
            }
            $transaction = Transaction::withTrashed()->findOrFail($row->id);
            $this->history->record($actor, 'transactions.permanently_deleted', 'transactions', 'Transaction deleted permanently', $transaction);
            $this->corrections->event($actor, $transaction, 'permanently_deleted');
            $this->history->redact($transaction);
            DB::table('transactions')->where('id', $row->id)->where('user_id', $actor->getKey())->delete();
        }
    }

    /** @param  list<string>  $ids */
    private function rows(User $actor, array $ids): Collection
    {
        return DB::table('transactions')->where('user_id', $actor->getKey())->whereIn('id', array_values(array_unique($ids)))
            ->get(['id', 'deleted_at', 'deletion_batch_id', 'source_account_id', 'destination_account_id', 'source_card_id', 'destination_card_id', 'category_id']);
    }

    private function lock(Collection $rows): void
    {
        $this->balances->lock([...$rows->pluck('source_account_id')->all(), ...$rows->pluck('destination_account_id')->all()], [...$rows->pluck('source_card_id')->all(), ...$rows->pluck('destination_card_id')->all()]);
    }

    private function recalculate(Collection $rows): void
    {
        $this->balances->recalculate([...$rows->pluck('source_account_id')->all(), ...$rows->pluck('destination_account_id')->all()], [...$rows->pluck('source_card_id')->all(), ...$rows->pluck('destination_card_id')->all()]);
    }
}
