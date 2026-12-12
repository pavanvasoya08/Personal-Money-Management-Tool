<?php

namespace App\Services\Finance;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Transaction correction history (MRD Part 9; Schema, transaction_corrections). Append-only: one row per
 * creation, edit, move to the Recycle Bin, restore and permanent deletion, written inside the same database
 * transaction as the change. Database triggers refuse any UPDATE or DELETE of these rows; permanent deletion
 * clears the stored values through pmm_redact_record_history (A1-06), leaving the reference, action, actor and
 * time.
 *
 * Values are stored as the user saw them (names rather than ids), so the history stays readable after an
 * account or category is renamed or deleted. They are the owner's own financial details and are shown only on
 * the owner's transaction page; no administrative screen reads this table.
 */
final class CorrectionHistory
{
    /** Field => label, in display order. */
    public const FIELDS = [
        'type' => 'Type',
        'status' => 'Status',
        'occurred_at' => 'Happened on',
        'amount' => 'Amount',
        'holding' => 'Account or card',
        'destination' => 'To',
        'category' => 'Category',
        'splits' => 'Split',
        'refund_of' => 'Refund of',
        'contact' => 'Payee or payer',
        'payment_method' => 'Payment method',
        'description' => 'Description',
        'notes' => 'Notes',
    ];

    /**
     * The transaction's current values in readable form (read from the database, so call it after saving).
     *
     * @return array<string, string|list<array{category: string, amount: string, note: ?string}>|null>
     */
    public function snapshot(string $transactionId): array
    {
        $t = DB::table('transactions')->where('id', $transactionId)->first();
        if ($t === null) {
            return [];
        }
        $owner = (string) $t->user_id;

        $splits = DB::table('transaction_splits as s')
            ->leftJoin('categories as c', 'c.id', '=', 's.category_id')
            ->where('s.user_id', $owner)->where('s.transaction_id', $transactionId)
            ->orderBy('s.created_at')->orderBy('s.id')
            ->get(['s.category_id', 's.amount', 's.note'])
            ->map(fn ($s) => ['category' => $this->categoryLabel($owner, $s->category_id), 'amount' => (string) $s->amount, 'note' => $s->note])
            ->all();

        $holding = match (true) {
            (bool) $t->debit_card_id => $this->cardLabel($owner, $t->debit_card_id).' · '.$this->accountLabel($owner, $t->source_account_id),
            (bool) $t->source_card_id => $this->cardLabel($owner, $t->source_card_id),
            default => $this->accountLabel($owner, $t->source_account_id),
        };

        return [
            'type' => (string) $t->type,
            'status' => (string) $t->status,
            'occurred_at' => (string) $t->occurred_at,
            'amount' => (string) $t->amount,
            'holding' => $holding,
            'destination' => $t->destination_account_id ? $this->accountLabel($owner, $t->destination_account_id)
                : ($t->destination_card_id ? $this->cardLabel($owner, $t->destination_card_id) : null),
            'category' => $t->category_id ? $this->categoryLabel($owner, $t->category_id) : null,
            'splits' => $splits === [] ? null : $splits,
            'refund_of' => $t->refund_of_transaction_id
                ? DB::table('transactions')->where('user_id', $owner)->where('id', $t->refund_of_transaction_id)->value('reference') : null,
            'contact' => $t->contact_id ? DB::table('contacts')->where('user_id', $owner)->where('id', $t->contact_id)->value('name') : null,
            'payment_method' => $t->payment_method_id ? DB::table('payment_methods')->where('id', $t->payment_method_id)->value('name') : null,
            'description' => $t->description,
            'notes' => $t->notes,
        ];
    }

    /** @param  array<string, mixed>  $values */
    public function created(User $actor, Transaction $transaction, array $values): void
    {
        $this->write($actor, $transaction, 'created', null, null, $this->withoutEmpty($values));
    }

    /**
     * Records an edit when anything readable changed. Returns the changed field names.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<string>
     */
    public function updated(User $actor, Transaction $transaction, array $before, array $after): array
    {
        $changed = [];
        foreach (array_keys(self::FIELDS) as $field) {
            if (($before[$field] ?? null) !== ($after[$field] ?? null)) {
                $changed[] = $field;
            }
        }
        if ($changed !== []) {
            $this->write($actor, $transaction, 'updated', $changed,
                array_intersect_key($before, array_flip($changed)), array_intersect_key($after, array_flip($changed)));
        }

        return $changed;
    }

    /** deleted, restored or permanently_deleted: the event only, no values. */
    public function event(User $actor, Transaction $transaction, string $action): void
    {
        $this->write($actor, $transaction, $action, null, null, null);
    }

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    private function write(User $actor, Transaction $transaction, string $action, ?array $fields, ?array $old, ?array $new): void
    {
        DB::table('transaction_corrections')->insert([
            'id' => (string) Str::ulid(),
            'user_id' => (string) $transaction->getAttribute('user_id'),
            'transaction_id' => (string) $transaction->getKey(),
            'transaction_reference' => (string) $transaction->getAttribute('reference'),
            'action' => $action,
            'changed_fields' => $fields === null ? null : json_encode($fields),
            'old_values' => $old === null ? null : json_encode($old, JSON_UNESCAPED_UNICODE),
            'new_values' => $new === null ? null : json_encode($new, JSON_UNESCAPED_UNICODE),
            'actor_id' => (string) $actor->getKey(),
            'created_at' => now('UTC')->format('Y-m-d H:i:s'),
        ]);
    }

    /** @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function withoutEmpty(array $values): array
    {
        return array_filter($values, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    private function accountLabel(string $owner, ?string $id): string
    {
        $a = $id ? DB::table('accounts')->where('user_id', $owner)->where('id', $id)->first(['name', 'account_number_last4']) : null;

        return $a ? $a->name.($a->account_number_last4 ? ' ••'.$a->account_number_last4 : '') : '—';
    }

    private function cardLabel(string $owner, ?string $id): string
    {
        $c = $id ? DB::table('cards')->where('user_id', $owner)->where('id', $id)->first(['name', 'card_last4']) : null;

        return $c ? $c->name.($c->card_last4 ? ' ••'.$c->card_last4 : '') : '—';
    }

    private function categoryLabel(string $owner, ?string $id): string
    {
        $c = $id ? DB::table('categories')->where('user_id', $owner)->where('id', $id)->first(['name', 'parent_id']) : null;
        if ($c === null) {
            return '—';
        }
        $parent = $c->parent_id ? DB::table('categories')->where('user_id', $owner)->where('id', $c->parent_id)->value('name') : null;

        return ($parent ? $parent.' › ' : '').$c->name;
    }
}
