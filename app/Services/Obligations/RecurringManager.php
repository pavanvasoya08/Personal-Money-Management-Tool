<?php

namespace App\Services\Obligations;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\RecurringOccurrence;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Finance\TransactionManager;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\Support\Recurrence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recurring transactions (REC; MRD Part 14; Financial Calculation Rules, Recurring transactions; Schema,
 * recurring_rules and recurring_occurrences).
 *
 * - A rule never posts a transaction by itself. Each due date produces one pending_confirmation occurrence (the
 *   unique (rule, due date) index stops a repeated or concurrent run from making a second one). Nothing counts
 *   until the user confirms it: confirming creates one normal transaction through the Transactions service, with
 *   any changes the user made (amount, date, account, category…), linked by transactions.recurring_occurrence_id
 *   (unique), and marks the occurrence posted. The occurrence row is locked, so it cannot be confirmed twice.
 * - Skipping creates no transaction. Editing a rule changes only what is not confirmed yet.
 * - Occurrences are produced for due dates up to the reminder lead time ahead, from the start date or the date
 *   the rule was resumed. Pause stops new occurrences; resume continues from the next date on or after today;
 *   end stops them for good. Occurrences already waiting stay until the user confirms or skips them.
 */
final class RecurringManager
{
    public const TYPES = ['income' => 'Income', 'expense' => 'Expense', 'transfer' => 'Transfer'];

    public const STATUSES = ['active' => 'Active', 'paused' => 'Paused', 'ended' => 'Ended'];

    public const OCCURRENCE_STATUSES = ['pending_confirmation' => 'Waiting for you', 'posted' => 'Confirmed', 'skipped' => 'Skipped'];

    /** How many occurrences one run may add for a rule; a later run continues. */
    private const BATCH = 60;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TransactionManager $transactions,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): RecurringRule
    {
        return DB::transaction(function () use ($owner, $data): RecurringRule {
            $attributes = $this->resolve($owner, $data, null);
            $rule = RecurringRule::newForOwner($owner, $attributes + ['status' => 'active', 'next_due_date' => $attributes['start_date']]);
            $rule->reference = $this->references->next($owner, 'REC');
            $rule->created_by = $owner->getKey();
            $rule->save();
            $this->history->record($owner, 'recurring.created', 'recurring', 'Recurring transaction added', $rule);
            $this->generate($rule->refresh());

            return $rule->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, RecurringRule $rule, array $data): RecurringRule
    {
        return DB::transaction(function () use ($actor, $rule, $data): RecurringRule {
            $locked = $this->lock($actor, $rule);
            $attributes = $this->resolve($actor, $data, $locked);
            $scheduleChanged = $attributes['start_date'] !== $locked->start_date->format('Y-m-d') || $attributes['frequency'] !== $locked->frequency
                || $attributes['interval'] !== (int) $locked->interval || $attributes['end_date'] !== $locked->end_date?->format('Y-m-d');
            $locked->fill($attributes);
            if ($scheduleChanged && $locked->status !== 'ended') {
                // Continue the new schedule after the last date that already has an occurrence (or from today).
                $last = DB::table('recurring_occurrences')->where('recurring_rule_id', $locked->getKey())->max('due_date');
                $from = max(Clock::today((string) $actor->getKey()), $last ? Clock::addDays((string) $last, 1) : $attributes['start_date']);
                $locked->next_due_date = $this->within($locked, Recurrence::onOrAfter($attributes['start_date'], $attributes['frequency'], $attributes['interval'], $from));
            }
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            if ($changed !== []) {
                $this->history->record($actor, 'recurring.updated', 'recurring', 'Recurring transaction edited', $locked, $changed);
            }
            $this->generate($locked->refresh());

            return $locked->refresh();
        });
    }

    /**
     * Confirm one occurrence: the one place a recurring rule leads to a real transaction.
     *
     * @param  array<string, mixed>  $data  the transaction as the user confirmed it (Transactions form fields)
     */
    public function confirm(User $actor, RecurringRule $rule, RecurringOccurrence $occurrence, array $data): Transaction
    {
        return DB::transaction(function () use ($actor, $rule, $occurrence, $data): Transaction {
            $locked = RecurringOccurrence::query()->ownedBy($actor)->where('recurring_rule_id', $rule->getKey())->whereKey($occurrence->getKey())->lockForUpdate()->first()
                ?? throw new FinanceRuleViolation('This occurrence is not part of this recurring transaction.');
            if ($locked->status !== 'pending_confirmation') {
                throw new FinanceRuleViolation('This occurrence is already '.strtolower(self::OCCURRENCE_STATUSES[$locked->status]).'.');
            }
            $type = $rule->txn_type;
            $transaction = $this->transactions->create($actor, [
                'type' => $type, 'status' => 'completed', 'amount' => (string) $data['amount'], 'occurred_at' => (string) $data['occurred_at'],
                'holding' => $type === 'transfer' ? null : (string) ($data['holding'] ?? ''),
                'from' => $type === 'transfer' ? (string) ($data['from'] ?? '') : null, 'to' => $type === 'transfer' ? (string) ($data['to'] ?? '') : null,
                'category_id' => $type === 'transfer' ? null : (string) ($data['category_id'] ?? ''),
                'contact_id' => $data['contact_id'] ?? $rule->contact_id, 'payment_method_id' => $data['payment_method_id'] ?? $rule->payment_method_id,
                'description' => $data['description'] ?? $rule->description ?? $rule->name, 'notes' => $data['notes'] ?? null,
                'confirm_duplicate' => $data['confirm_duplicate'] ?? null,
            ]);
            DB::table('transactions')->where('id', $transaction->getKey())->update(['recurring_occurrence_id' => $locked->getKey()]);
            DB::table('recurring_occurrences')->where('id', $locked->getKey())->update(['status' => 'posted', 'updated_by' => $actor->getKey(), 'updated_at' => now('UTC')]);
            $this->history->record($actor, 'recurring.confirmed', 'recurring', 'Occurrence confirmed', $rule);

            return $transaction->refresh();
        });
    }

    public function skip(User $actor, RecurringRule $rule, RecurringOccurrence $occurrence): void
    {
        DB::transaction(function () use ($actor, $rule, $occurrence): void {
            $locked = RecurringOccurrence::query()->ownedBy($actor)->where('recurring_rule_id', $rule->getKey())->whereKey($occurrence->getKey())->lockForUpdate()->first()
                ?? throw new FinanceRuleViolation('This occurrence is not part of this recurring transaction.');
            if ($locked->status !== 'pending_confirmation') {
                throw new FinanceRuleViolation('This occurrence is already '.strtolower(self::OCCURRENCE_STATUSES[$locked->status]).'.');
            }
            DB::table('recurring_occurrences')->where('id', $locked->getKey())->update(['status' => 'skipped', 'updated_by' => $actor->getKey(), 'updated_at' => now('UTC')]);
            $this->history->record($actor, 'recurring.skipped', 'recurring', 'Occurrence skipped', $rule);
        });
    }

    public function changeStatus(User $actor, RecurringRule $rule, string $action): void
    {
        DB::transaction(function () use ($actor, $rule, $action): void {
            $locked = $this->lock($actor, $rule);
            [$from, $to, $event] = match ($action) {
                'pause' => [['active'], 'paused', 'paused'],
                'resume' => [['paused'], 'active', 'resumed'],
                'end' => [['active', 'paused'], 'ended', 'ended'],
                default => throw new FinanceRuleViolation('Unknown action.'),
            };
            if (! in_array($locked->status, $from, true)) {
                throw new FinanceRuleViolation('This recurring transaction is '.strtolower(self::STATUSES[$locked->status]).'.');
            }
            $locked->status = $to;
            if ($action === 'resume') {
                $today = Clock::today((string) $actor->getKey());
                $last = DB::table('recurring_occurrences')->where('recurring_rule_id', $locked->getKey())->max('due_date');
                $from = max($today, $last ? Clock::addDays((string) $last, 1) : $today);
                $locked->next_due_date = $this->within($locked, Recurrence::onOrAfter($locked->start_date->format('Y-m-d'), $locked->frequency, (int) $locked->interval, $from));
            }
            if ($action === 'end') {
                $locked->next_due_date = null;
            }
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->history->record($actor, 'recurring.'.$event, 'recurring', 'Recurring transaction '.$event, $locked, ['status']);
            $this->generate($locked->refresh());
        });
    }

    /**
     * Produce the pending occurrences that are due (up to the reminder lead time ahead) and move next_due_date on.
     * Idempotent and safe to retry or run twice at once: the rule row is locked and (rule, due date) is unique.
     * It never creates a transaction.
     */
    public function generate(RecurringRule $rule, ?string $today = null): int
    {
        if ($rule->status !== 'active' || $rule->trashed() || $rule->next_due_date === null) {
            return 0;
        }

        return DB::transaction(function () use ($rule, $today): int {
            $locked = RecurringRule::query()->whereKey($rule->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'active' || $locked->next_due_date === null) {
                return 0;
            }
            $userId = (string) $locked->user_id;
            $today ??= Clock::today($userId);
            $until = Clock::addDays($today, Clock::reminderTiming($userId)['lead']);
            if ($locked->end_date !== null && $locked->end_date->format('Y-m-d') < $until) {
                $until = $locked->end_date->format('Y-m-d');
            }
            $anchor = $locked->start_date->format('Y-m-d');
            $dates = Recurrence::between($anchor, $locked->frequency, (int) $locked->interval, $locked->next_due_date->format('Y-m-d'), $until, self::BATCH);
            $now = now('UTC');
            $added = 0;
            foreach ($dates as $date) {
                $added += DB::table('recurring_occurrences')->insertOrIgnore([
                    'id' => (string) Str::ulid(), 'user_id' => $userId, 'recurring_rule_id' => $locked->getKey(), 'due_date' => $date,
                    'status' => 'pending_confirmation', 'created_by' => $userId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            if ($dates !== []) {
                $next = $this->within($locked, Recurrence::after($anchor, $locked->frequency, (int) $locked->interval, end($dates)));
                $locked->next_due_date = $next;
                if ($next === null) {
                    $locked->status = 'ended';
                }
                $locked->save();
            }

            return $added;
        });
    }

    public function delete(User $actor, RecurringRule $rule): void
    {
        $this->lifecycle->softDelete($actor, $rule, 'recurring', 'this recurring transaction', '', afterChange: function () use ($rule): void {
            $row = DB::table('recurring_rules')->where('id', $rule->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
            DB::table('recurring_occurrences')->where('recurring_rule_id', $rule->getKey())->whereNull('deleted_at')
                ->update(['deleted_at' => $row->deleted_at, 'deleted_by' => $row->deleted_by, 'deletion_batch_id' => $row->deletion_batch_id, 'updated_at' => $row->deleted_at]);
        });
    }

    public function restore(User $actor, RecurringRule $rule): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $rule, 'recurring', 'this recurring transaction',
            beforeRestore: function () use ($rule, &$batch): void {
                $batch = (string) DB::table('recurring_rules')->where('id', $rule->getKey())->value('deletion_batch_id');
                foreach (['source_account_id' => 'accounts', 'destination_account_id' => 'accounts', 'source_card_id' => 'cards', 'destination_card_id' => 'cards', 'category_id' => 'categories', 'contact_id' => 'contacts'] as $column => $table) {
                    if ($rule->{$column} && DB::table($table)->where('id', $rule->{$column})->whereNotNull('deleted_at')->exists()) {
                        throw new FinanceRuleViolation('Restore what this recurring transaction uses first (an account, card, category or contact).');
                    }
                }
            },
            afterChange: function () use ($rule, &$batch): void {
                DB::table('recurring_occurrences')->where('recurring_rule_id', $rule->getKey())->where('deletion_batch_id', $batch)
                    ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
            });
    }

    public function forceDelete(User $actor, RecurringRule $rule): void
    {
        DB::transaction(function () use ($actor, $rule): void {
            if (DB::table('recurring_rules')->where('id', $rule->getKey())->value('deleted_at') === null) {
                throw new FinanceRuleViolation('Move this recurring transaction to the Recycle Bin before deleting it permanently.');
            }
            // Confirmed transactions stay; they simply no longer point to an occurrence.
            DB::table('transactions')->where('user_id', $actor->getKey())
                ->whereIn('recurring_occurrence_id', DB::table('recurring_occurrences')->where('recurring_rule_id', $rule->getKey())->select('id'))
                ->update(['recurring_occurrence_id' => null]);
            $this->lifecycle->forceDelete($actor, $rule, 'recurring', 'this recurring transaction', ignoreUses: ['recurring_occurrences']);
        });
    }

    /** The date, or null once it is past the end date. */
    private function within(RecurringRule $rule, string $date): ?string
    {
        return $rule->end_date !== null && $date > $rule->end_date->format('Y-m-d') ? null : $date;
    }

    /** @param  array<string, mixed>  $data @return array<string, mixed> */
    private function resolve(User $owner, array $data, ?RecurringRule $existing): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            throw new FinanceRuleViolation('Enter a name of up to 150 characters, for example "Salary" or "Rent".', 'name');
        }
        $type = $existing?->txn_type ?? (string) ($data['txn_type'] ?? '');
        if (! array_key_exists($type, self::TYPES)) {
            throw new FinanceRuleViolation('Choose income, expense or transfer.', 'txn_type');
        }
        $amount = Money::normalize((string) $data['amount']);
        if (Money::compare($amount, '0') <= 0) {
            throw new FinanceRuleViolation('Enter the usual amount.', 'amount');
        }
        $frequency = (string) ($data['frequency'] ?? '');
        if (! array_key_exists($frequency, Recurrence::RULE_FREQUENCIES)) {
            throw new FinanceRuleViolation('Choose how often it happens.', 'frequency');
        }
        $interval = (int) ($data['interval'] ?? 1);
        if ($interval < 1 || $interval > 366) {
            throw new FinanceRuleViolation('Enter how many periods apart, from 1 to 366.', 'interval');
        }
        $start = (string) ($data['start_date'] ?? '');
        $end = filled($data['end_date'] ?? null) ? (string) $data['end_date'] : null;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            throw new FinanceRuleViolation('Choose the first date.', 'start_date');
        }
        if ($end !== null && $end < $start) {
            throw new FinanceRuleViolation('The end date cannot be before the first date.', 'end_date');
        }

        $attributes = [
            'name' => $name, 'txn_type' => $type, 'amount' => $amount, 'frequency' => $frequency, 'interval' => $interval,
            'start_date' => $start, 'end_date' => $end, 'source_account_id' => null, 'source_card_id' => null,
            'destination_account_id' => null, 'destination_card_id' => null, 'category_id' => null,
            'description' => filled($data['description'] ?? null) ? mb_substr(trim((string) $data['description']), 0, 255) : null,
            'contact_id' => null, 'payment_method_id' => null,
        ];
        if ($type === 'transfer') {
            [$fromKind, $fromId] = $this->holding($owner, (string) ($data['from'] ?? ''), 'from');
            [$toKind, $toId, $toCard] = $this->holding($owner, (string) ($data['to'] ?? ''), 'to');
            if ($fromKind !== 'account') {
                throw new FinanceRuleViolation('Transfers start from an account.', 'from');
            }
            if (($toKind === 'account' && $toId === $fromId) || ($toCard && $toCard->card_type === 'debit')) {
                throw new FinanceRuleViolation('Choose a different account, or a credit or prepaid card.', 'to');
            }
            $attributes['source_account_id'] = $fromId;
            $attributes[$toKind === 'account' ? 'destination_account_id' : 'destination_card_id'] = $toId;
        } else {
            [$kind, $id] = $this->holding($owner, (string) ($data['holding'] ?? ''), 'holding');
            if ($type === 'income' && $kind !== 'account') {
                throw new FinanceRuleViolation('Income is received into an account.', 'holding');
            }
            $attributes[$kind === 'account' ? 'source_account_id' : 'source_card_id'] = $id;
            $category = Category::query()->ownedBy($owner)->whereKey((string) ($data['category_id'] ?? ''))->where('kind', $type)->first();
            if ($category === null || ($category->is_archived && $existing?->category_id !== $category->getKey())) {
                throw new FinanceRuleViolation('Choose '.($type === 'income' ? 'an income' : 'an expense').' category.', 'category_id');
            }
            $attributes['category_id'] = $category->getKey();
        }
        if (filled($data['contact_id'] ?? null)) {
            $contact = Contact::withTrashed()->ownedBy($owner)->whereKey((string) $data['contact_id'])->first();
            if ($contact === null || ($contact->trashed() && $existing?->contact_id !== $contact->getKey())) {
                throw new FinanceRuleViolation('Choose one of your payees or payers.', 'contact_id');
            }
            $attributes['contact_id'] = $contact->getKey();
        }
        if (filled($data['payment_method_id'] ?? null)) {
            $method = PaymentMethod::query()->whereKey((string) $data['payment_method_id'])->first();
            if ($method === null || (! $method->is_active && $existing?->payment_method_id !== $method->getKey())) {
                throw new FinanceRuleViolation('Choose an available payment method.', 'payment_method_id');
            }
            $attributes['payment_method_id'] = $method->getKey();
        }

        return $attributes;
    }

    /** @return array{0: string, 1: string, 2: ?Card} */
    private function holding(User $owner, string $value, string $field): array
    {
        [$kind, $id] = array_pad(explode(':', $value, 2), 2, '');
        if ($kind === 'account' && Account::query()->ownedBy($owner)->whereKey($id)->exists()) {
            return ['account', $id, null];
        }
        if ($kind === 'card' && ($card = Card::query()->ownedBy($owner)->whereKey($id)->first())) {
            return ['card', $id, $card];
        }

        throw new FinanceRuleViolation('Choose one of your accounts or cards.', $field);
    }

    private function lock(User $actor, RecurringRule $rule): RecurringRule
    {
        return RecurringRule::query()->ownedBy($actor)->whereKey($rule->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This recurring transaction no longer exists.');
    }
}
