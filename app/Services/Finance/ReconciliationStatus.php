<?php

namespace App\Services\Finance;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether a transaction is ticked in a reconciliation (Schema: reconciliation status is read from
 * reconciliation_items; it is not copied onto the transaction). Used to show "Reconciled" and to warn before an
 * edit that would stop a completed reconciliation from matching its statement.
 */
final class ReconciliationStatus
{
    /** @return list<array{id: string, status: string, statement_date: string}> */
    public function of(User $owner, Transaction $transaction): array
    {
        return DB::table('reconciliation_items as i')->join('reconciliations as r', 'r.id', '=', 'i.reconciliation_id')
            ->where('i.user_id', $owner->getKey())->where('i.transaction_id', $transaction->getKey())
            ->whereNull('i.deleted_at')->whereNull('r.deleted_at')
            ->orderBy('r.statement_date')->get(['r.id', 'r.status', 'r.statement_date'])
            ->map(fn ($r) => ['id' => (string) $r->id, 'status' => (string) $r->status, 'statement_date' => (string) $r->statement_date])->all();
    }
}
