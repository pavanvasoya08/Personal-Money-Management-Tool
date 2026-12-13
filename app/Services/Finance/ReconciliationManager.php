<?php

namespace App\Services\Finance;

use App\Models\Account;
use App\Models\Card;
use App\Models\Reconciliation;
use App\Models\User;
use App\Support\Money;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Account reconciliation (MRD Part 15; Financial Calculation Rules, Account reconciliation): the user compares
 * the app's records with a bank or card statement by hand and ticks the entries that appear on it. Nothing is
 * imported; no bank is contacted.
 *
 * - Starting balance = the statement balance of the previous completed reconciliation of the same account or
 *   card, or its opening balance for the first one.
 * - Signed amount = + for money into the account, − for money out. For a credit card it is reversed, because
 *   its statement shows what is owed (outstanding). A prepaid card's statement shows the money on it, so it
 *   is read like an account.
 * - Cleared balance = starting balance + the signed amounts of the ticked entries; difference = statement
 *   balance − cleared balance. It can be completed only when the difference is ₹0.00.
 * - Entries offered: completed, non-deleted transactions of that account or card from its opening date up to
 *   the end of the statement date, not already cleared in a completed reconciliation of the same account or card.
 * - One reconciliation in progress per account or card; each new statement date is after the last completed
 *   one. A completed reconciliation is a record and cannot be changed or deleted (Schema: Recycle Bin only while
 *   in progress).
 */
final class ReconciliationManager
{
    use Masters;

    public function __construct(private readonly RecordLifecycle $lifecycle, private readonly FinanceHistory $history) {}

    /**
     * Accounts and credit or prepaid cards that can be reconciled. A debit card spends from its account, so
     * that account is reconciled instead.
     *
     * @return array<string, list<array{value: string, label: string}>>
     */
    public function holdingOptions(User $owner, ?Reconciliation $keep = null): array
    {
        $accounts = Account::query()->ownedBy($owner)->orderBy('name')->get()
            ->map(fn (Account $a) => ['value' => 'account:'.$a->id, 'label' => $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '').($a->status === 'closed' ? ' (closed)' : '')])->all();
        $cards = Card::query()->ownedBy($owner)->where('card_type', '<>', 'debit')->orderBy('name')->get()
            ->map(fn (Card $c) => ['value' => 'card:'.$c->id, 'label' => $c->name.($c->card_last4 ? ' ••'.$c->card_last4 : '').' · '.ucfirst($c->card_type)])->all();

        return ['Accounts' => $accounts, 'Cards' => $cards];
    }

    /** @param  array{holding: string, statement_date: string, statement_closing_balance: string}  $data */
    public function create(User $owner, array $data): Reconciliation
    {
        return DB::transaction(function () use ($owner, $data): Reconciliation {
            [$column, $holding] = $this->holding($owner, (string) $data['holding']);
            DB::table($column === 'account_id' ? 'accounts' : 'cards')->where('id', $holding->getKey())->lockForUpdate()->first(['id']);

            $open = Reconciliation::query()->ownedBy($owner)->where($column, $holding->getKey())->where('status', 'in_progress')->first();
            if ($open !== null) {
                throw new FinanceRuleViolation('This '.($column === 'account_id' ? 'account' : 'card').' already has a reconciliation in progress (statement of '.$open->statement_date->format('d M Y').'). Finish or delete it first.', 'holding');
            }
            $this->assertStatementDate($owner, $column, $holding, (string) $data['statement_date'], null);

            $reconciliation = Reconciliation::newForOwner($owner, [
                $column => $holding->getKey(),
                'statement_date' => $data['statement_date'],
                'statement_closing_balance' => Money::normalize((string) $data['statement_closing_balance']),
                'status' => 'in_progress',
            ]);
            $reconciliation->cleared_balance = '0.00';
            $reconciliation->difference = '0.00';
            $reconciliation->created_by = $owner->getKey();
            $reconciliation->save();
            $this->storeFigures($reconciliation);
            $this->history->record($owner, 'reconciliation.created', 'reconciliation', 'Reconciliation started', $reconciliation);

            return $reconciliation->refresh();
        });
    }

    /**
     * Save the statement details and the ticked entries (replacing the earlier ticks).
     *
     * @param  array{statement_date: string, statement_closing_balance: string, cleared?: list<string>}  $data
     */
    public function update(User $actor, Reconciliation $reconciliation, array $data): Reconciliation
    {
        return DB::transaction(function () use ($actor, $reconciliation, $data): Reconciliation {
            $locked = $this->lockInProgress($actor, $reconciliation);
            [$column, $holding] = $this->holdingOf($locked);
            $this->assertStatementDate($actor, $column, $holding, (string) $data['statement_date'], $locked);

            $locked->statement_date = $data['statement_date'];
            $locked->statement_closing_balance = Money::normalize((string) $data['statement_closing_balance']);
            $locked->updated_by = $actor->getKey();
            $locked->save();

            $ticked = array_values(array_unique(array_filter(array_map('strval', (array) ($data['cleared'] ?? [])))));
            $allowed = $this->candidates($locked)->pluck('id')->all();
            if (array_diff($ticked, $allowed) !== []) {
                throw new FinanceRuleViolation('Some ticked entries are no longer available for this statement. Reload the page and tick them again.', 'cleared');
            }
            DB::table('reconciliation_items')->where('user_id', $actor->getKey())->where('reconciliation_id', $locked->getKey())->delete();
            $now = now('UTC')->format('Y-m-d H:i:s');
            foreach ($ticked as $transactionId) {
                DB::table('reconciliation_items')->insert([
                    'id' => (string) Str::ulid(), 'user_id' => $actor->getKey(), 'reconciliation_id' => $locked->getKey(), 'transaction_id' => $transactionId,
                    'is_cleared' => true, 'created_by' => $actor->getKey(), 'updated_by' => $actor->getKey(), 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $this->storeFigures($locked);
            $this->history->record($actor, 'reconciliation.updated', 'reconciliation', 'Reconciliation saved', $locked);

            return $locked->refresh();
        });
    }

    public function complete(User $actor, Reconciliation $reconciliation): Reconciliation
    {
        return DB::transaction(function () use ($actor, $reconciliation): Reconciliation {
            $locked = $this->lockInProgress($actor, $reconciliation);
            $figures = $this->storeFigures($locked);
            if (Money::compare($figures['difference'], '0') !== 0) {
                throw new FinanceRuleViolation('The difference must be ₹0.00 to complete. It is '.Money::format($figures['difference']).'.', 'cleared');
            }
            $locked->status = 'completed';
            $locked->completed_at = now('UTC');
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->history->record($actor, 'reconciliation.completed', 'reconciliation', 'Reconciliation completed', $locked);

            return $locked->refresh();
        });
    }

    public function delete(User $actor, Reconciliation $reconciliation): void
    {
        DB::transaction(function () use ($actor, $reconciliation): void {
            $this->lockInProgress($actor, $reconciliation, 'A completed reconciliation is kept as a record and cannot be deleted.');
            $this->lifecycle->softDelete($actor, $reconciliation, 'reconciliation', 'this reconciliation', '',
                afterChange: function () use ($reconciliation): void {
                    // Ticked entries go with it (same batch), so those transactions can be changed again.
                    $parent = DB::table('reconciliations')->where('id', $reconciliation->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
                    DB::table('reconciliation_items')->where('user_id', $reconciliation->user_id)->where('reconciliation_id', $reconciliation->getKey())->whereNull('deleted_at')
                        ->update(['deleted_at' => $parent->deleted_at, 'deleted_by' => $parent->deleted_by, 'deletion_batch_id' => $parent->deletion_batch_id, 'updated_at' => $parent->deleted_at]);
                });
        });
    }

    public function restore(User $actor, Reconciliation $reconciliation): void
    {
        DB::transaction(function () use ($actor, $reconciliation): void {
            $batch = null;
            $this->lifecycle->restore($actor, $reconciliation, 'reconciliation', 'this reconciliation',
                beforeRestore: function () use ($actor, $reconciliation, &$batch): void {
                    $batch = DB::table('reconciliations')->where('id', $reconciliation->getKey())->value('deletion_batch_id');
                    $column = $reconciliation->account_id ? 'account_id' : 'card_id';
                    $model = $column === 'account_id' ? Account::class : Card::class;
                    if (! $model::query()->ownedBy($actor)->whereKey($reconciliation->{$column})->exists()) {
                        throw new FinanceRuleViolation('Restore the '.($column === 'account_id' ? 'account' : 'card').' first.');
                    }
                    if (Reconciliation::query()->ownedBy($actor)->where($column, $reconciliation->{$column})->where('status', 'in_progress')->exists()) {
                        throw new FinanceRuleViolation('Another reconciliation of this '.($column === 'account_id' ? 'account' : 'card').' is in progress. Finish or delete it first.');
                    }
                    $gone = DB::table('reconciliation_items as i')->join('transactions as t', 't.id', '=', 'i.transaction_id')
                        ->where('i.user_id', $actor->getKey())->where('i.reconciliation_id', $reconciliation->getKey())->where('i.deletion_batch_id', $batch)
                        ->whereNotNull('t.deleted_at')->count();
                    if ($gone > 0) {
                        throw new FinanceRuleViolation($gone.' ticked '.($gone === 1 ? 'entry is' : 'entries are').' in the Recycle Bin. Restore '.($gone === 1 ? 'it' : 'them').' first, or start a new reconciliation.');
                    }
                },
                afterChange: function () use ($actor, $reconciliation, &$batch): void {
                    DB::table('reconciliation_items')->where('user_id', $actor->getKey())->where('reconciliation_id', $reconciliation->getKey())
                        ->where('deletion_batch_id', $batch)
                        ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
                    $this->storeFigures(Reconciliation::query()->ownedBy($actor)->findOrFail($reconciliation->getKey()));
                });
        });
    }

    public function forceDelete(User $actor, Reconciliation $reconciliation): void
    {
        // Its ticked entries cascade with it; the transactions themselves are untouched.
        $this->lifecycle->forceDelete($actor, $reconciliation, 'reconciliation', 'this reconciliation');
    }

    /**
     * The working figures, straight from the ticked entries.
     *
     * @return array{start: string, statement: string, cleared: string, difference: string, ticked: int}
     */
    public function figures(Reconciliation $reconciliation): array
    {
        $start = $this->startingBalance($reconciliation);
        // In progress, a tick counts only while its entry is still offered (completed, not deleted, up to the
        // statement date), so the figures always match the list on screen.
        $ticked = $this->entries($reconciliation)->where('ticked', true);
        $cleared = $ticked->reduce(fn (string $sum, object $t) => Money::add($sum, $t->signed), $start);
        $statement = Money::normalize((string) $reconciliation->statement_closing_balance);

        return ['start' => $start, 'statement' => $statement, 'cleared' => $cleared, 'difference' => Money::subtract($statement, $cleared), 'ticked' => $ticked->count()];
    }

    /**
     * Entries offered for ticking (in progress), or the ticked entries as they were completed, oldest first, each
     * with id, reference, occurred_at, type, description, amount, signed and ticked.
     *
     * @return Collection<int, object>
     */
    public function entries(Reconciliation $reconciliation): Collection
    {
        $ticked = DB::table('reconciliation_items')->where('user_id', $reconciliation->user_id)->where('reconciliation_id', $reconciliation->getKey())
            ->whereNull('deleted_at')->pluck('transaction_id')->all();

        if ($reconciliation->status === 'completed') {
            $rows = DB::table('transactions')->where('user_id', $reconciliation->user_id)->whereIn('id', $ticked)
                ->orderBy('occurred_at')->orderBy('reference')->get();
        } else {
            $rows = $this->candidates($reconciliation);
        }
        [$column, $holding] = $this->holdingOf($reconciliation);

        return $rows->map(function (object $t) use ($column, $holding, $ticked): object {
            $t->signed = $this->signed($t, $column, $holding);
            $t->ticked = in_array($t->id, $ticked, true);

            return $t;
        })->values();
    }

    /** The starting balance (see the class notes). Decimal string. */
    public function startingBalance(Reconciliation $reconciliation): string
    {
        [$column, $holding] = $this->holdingOf($reconciliation);
        $previous = Reconciliation::query()->ownedBy((string) $reconciliation->user_id)->where($column, $holding->getKey())
            ->where('status', 'completed')->where('id', '<>', $reconciliation->getKey())
            ->when($reconciliation->status === 'completed', fn ($q) => $q->where('statement_date', '<', $reconciliation->statement_date->format('Y-m-d')))
            ->orderByDesc('statement_date')->first();
        if ($previous !== null) {
            return Money::normalize((string) $previous->statement_closing_balance);
        }
        if ($column === 'account_id') {
            return Money::normalize((string) $holding->opening_balance);
        }

        return $holding->card_type === 'prepaid' ? Money::negate((string) $holding->opening_outstanding) : Money::normalize((string) $holding->opening_outstanding);
    }

    /** @return Collection<int, object> completed, non-deleted transactions of the holding that can be ticked */
    private function candidates(Reconciliation $reconciliation): Collection
    {
        [$column, $holding] = $this->holdingOf($reconciliation);
        $owner = (string) $reconciliation->user_id;
        $id = $holding->getKey();
        $opening = $column === 'account_id' ? $holding->opening_balance_date?->format('Y-m-d') : $holding->opening_outstanding_date?->format('Y-m-d');
        $end = (new DateTimeImmutable($reconciliation->statement_date->format('Y-m-d')))->modify('+1 day')->format('Y-m-d');

        $clearedElsewhere = DB::table('reconciliation_items as i')->join('reconciliations as r', 'r.id', '=', 'i.reconciliation_id')
            ->where('i.user_id', $owner)->whereNull('i.deleted_at')->whereNull('r.deleted_at')->where('r.status', 'completed')
            ->where('r.'.$column, $id)->where('r.id', '<>', $reconciliation->getKey())->select('i.transaction_id');

        return DB::table('transactions')->where('user_id', $owner)->whereNull('deleted_at')->where('status', 'completed')
            ->where(fn ($q) => $column === 'account_id'
                ? $q->where('source_account_id', $id)->orWhere('destination_account_id', $id)
                : $q->where('source_card_id', $id)->orWhere('destination_card_id', $id))
            ->when($opening, fn ($q, $date) => $q->where('occurred_at', '>=', $this->dayStartUtc($owner, $date)))
            ->where('occurred_at', '<', $this->dayStartUtc($owner, $end))
            ->whereNotIn('id', $clearedElsewhere)
            ->orderBy('occurred_at')->orderBy('reference')
            ->get();
    }

    /** + money into the account (− for a credit card's outstanding, see the class notes). */
    private function signed(object $t, string $column, Account|Card $holding): string
    {
        $id = $holding->getKey();
        $amount = Money::normalize((string) $t->amount);

        if ($column === 'account_id') {
            $in = ($t->source_account_id === $id && in_array($t->type, ['income', 'refund', 'obligation_in'], true))
                || ($t->type === 'transfer' && $t->destination_account_id === $id);

            return $in ? $amount : Money::negate($amount);
        }

        // Card outstanding: purchases raise it; refunds and payments to the card lower it.
        $raises = $t->source_card_id === $id && in_array($t->type, ['expense', 'obligation_out'], true);
        $owed = $raises ? $amount : Money::negate($amount);

        return $holding->card_type === 'prepaid' ? Money::negate($owed) : $owed;
    }

    /** @return array{start: string, statement: string, cleared: string, difference: string, ticked: int} */
    private function storeFigures(Reconciliation $reconciliation): array
    {
        $figures = $this->figures($reconciliation);
        DB::table('reconciliations')->where('id', $reconciliation->getKey())->update(['cleared_balance' => $figures['cleared'], 'difference' => $figures['difference']]);

        return $figures;
    }

    private function lockInProgress(User $actor, Reconciliation $reconciliation, string $whenCompleted = 'This reconciliation is completed and kept as it is.'): Reconciliation
    {
        $locked = Reconciliation::query()->ownedBy($actor)->whereKey($reconciliation->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This reconciliation no longer exists.');
        if ($locked->status !== 'in_progress') {
            throw new FinanceRuleViolation($whenCompleted);
        }

        return $locked;
    }

    private function assertStatementDate(User $owner, string $column, Account|Card $holding, string $date, ?Reconciliation $self): void
    {
        $opening = $column === 'account_id' ? $holding->opening_balance_date?->format('Y-m-d') : $holding->opening_outstanding_date?->format('Y-m-d');
        if ($opening !== null && $date < $opening) {
            throw new FinanceRuleViolation('The statement date is before the opening date ('.(new DateTimeImmutable($opening))->format('d M Y').').', 'statement_date');
        }
        $last = Reconciliation::query()->ownedBy($owner)->where($column, $holding->getKey())->where('status', 'completed')
            ->when($self, fn ($q, $r) => $q->where('id', '<>', $r->getKey()))->max('statement_date');
        if ($last !== null && $date <= (string) $last) {
            throw new FinanceRuleViolation('The last completed reconciliation is for '.(new DateTimeImmutable((string) $last))->format('d M Y').'. Choose a later statement date.', 'statement_date');
        }
    }

    /** "account:<id>" or "card:<id>" (credit or prepaid) → [column, model]. @return array{0: string, 1: Account|Card} */
    private function holding(User $owner, string $value): array
    {
        [$kind, $id] = array_pad(explode(':', $value, 2), 2, '');
        if ($kind === 'account' && ($account = Account::query()->ownedBy($owner)->whereKey($id)->first())) {
            return ['account_id', $account];
        }
        if ($kind === 'card' && ($card = Card::query()->ownedBy($owner)->whereKey($id)->where('card_type', '<>', 'debit')->first())) {
            return ['card_id', $card];
        }

        throw new FinanceRuleViolation('Choose one of your accounts, or a credit or prepaid card.', 'holding');
    }

    /** @return array{0: string, 1: Account|Card} the reconciled account or card, even if it is now in the Recycle Bin */
    public function holdingOf(Reconciliation $reconciliation): array
    {
        return $reconciliation->account_id
            ? ['account_id', Account::withTrashed()->ownedBy((string) $reconciliation->user_id)->findOrFail($reconciliation->account_id)]
            : ['card_id', Card::withTrashed()->ownedBy((string) $reconciliation->user_id)->findOrFail($reconciliation->card_id)];
    }
}
