<?php

namespace App\Services\Obligations;

use App\Models\Account;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Finance\TransactionManager;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\Support\Recurrence;
use App\View\Display;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Subscriptions (SUB; MRD Part 14 "Subscription Manager"; Financial Calculation Rules, Subscriptions).
 *
 * - A subscription is a configuration only. It never creates a transaction by itself: no schedule, reminder or
 *   "renews automatically" setting moves money. The user records each payment.
 * - A charge (one billing cycle) opens when its renewal date is within the reminder lead time; its amount_due is
 *   copied from the subscription, so a later price change only affects later charges.
 * - Paying a charge creates one ordinary expense (account or card) in the subscription's category through the
 *   Transactions service, linked to the charge (charge_payment). Payments can be partial; they can never add up
 *   to more than the charge. The charge row is locked, so two submissions cannot both pay it.
 * - Pause stops new charges; resume picks the next renewal date; cancel stops new charges for good. None of them
 *   refunds or reverses anything already paid. Deleting a subscription keeps its payments as ordinary expenses.
 */
final class SubscriptionManager
{
    public const STATUSES = ['active' => 'Active', 'paused' => 'Paused', 'cancelled' => 'Cancelled'];

    public const CHARGE_STATUSES = ['due' => 'Due', 'overdue' => 'Overdue', 'partially_paid' => 'Partly paid', 'paid' => 'Paid', 'skipped' => 'Skipped'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TransactionManager $transactions,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): Subscription
    {
        return DB::transaction(function () use ($owner, $data): Subscription {
            $subscription = Subscription::newForOwner($owner, $this->resolve($owner, $data, null) + ['status' => 'active']);
            $subscription->reference = $this->references->next($owner, 'SUB');
            $subscription->created_by = $owner->getKey();
            $subscription->save();
            $this->history->record($owner, 'subscriptions.created', 'subscriptions', 'Subscription added', $subscription);
            $this->openDue($subscription->refresh());

            return $subscription->refresh();
        });
    }

    /** Future charges use the new amount, cycle and category; charges already open keep what they were opened with. @param  array<string, mixed>  $data */
    public function update(User $actor, Subscription $subscription, array $data): Subscription
    {
        return DB::transaction(function () use ($actor, $subscription, $data): Subscription {
            $locked = $this->lock($actor, $subscription);
            $attributes = $this->resolve($actor, $data, $locked);
            $open = DB::table('subscription_charges')->where('subscription_id', $locked->getKey())->whereNull('deleted_at')->whereIn('status', SubscriptionLedger::OPEN)->exists();
            if ($open && $attributes['next_renewal_date'] !== $locked->next_renewal_date->format('Y-m-d')) {
                throw new FinanceRuleViolation('A charge is still open. Pay or skip it before changing the renewal date.', 'next_renewal_date');
            }
            $locked->fill($attributes);
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            if ($changed !== []) {
                $this->history->record($actor, 'subscriptions.updated', 'subscriptions', 'Subscription edited', $locked, $changed);
            }
            $this->openDue($locked->refresh());

            return $locked->refresh();
        });
    }

    /**
     * Record a payment against a charge: one expense through the Transactions service, linked to the charge.
     *
     * @param  array<string, mixed>  $data  amount, occurred_at, holding, category_id, description, notes, confirm_duplicate
     */
    public function pay(User $actor, Subscription $subscription, SubscriptionCharge $charge, array $data): Transaction
    {
        return DB::transaction(function () use ($actor, $subscription, $charge, $data) {
            $locked = SubscriptionCharge::query()->ownedBy($actor)->where('subscription_id', $subscription->getKey())->whereKey($charge->getKey())->lockForUpdate()->first()
                ?? throw new FinanceRuleViolation('This charge is not part of this subscription.');
            if (! in_array($locked->status, SubscriptionLedger::OPEN, true)) {
                throw new FinanceRuleViolation('This charge is already '.strtolower(self::CHARGE_STATUSES[$locked->status]).'.');
            }
            $paid = ObligationLinks::paid((string) $actor->getKey(), 'subscription_charge_id', $locked->getKey())['applied'];
            $remaining = Money::subtract((string) $locked->amount_due, $paid);
            $amount = Money::normalize((string) $data['amount']);
            if (Money::compare($amount, '0') <= 0) {
                throw new FinanceRuleViolation('Enter an amount greater than zero.', 'amount');
            }
            if (Money::compare($amount, $remaining) > 0) {
                throw new FinanceRuleViolation('This is more than the charge still needs ('.Money::format($remaining).'). If the price went up, edit the subscription for later charges and record the difference as a separate expense.', 'amount');
            }
            $transaction = $this->transactions->create($actor, [
                'type' => 'expense', 'status' => 'completed', 'amount' => $amount, 'occurred_at' => (string) $data['occurred_at'],
                'holding' => (string) ($data['holding'] ?? ''), 'category_id' => (string) (($data['category_id'] ?? '') ?: $subscription->category_id),
                'contact_id' => $subscription->contact_id, 'payment_method_id' => $data['payment_method_id'] ?? null,
                'description' => filled($data['description'] ?? null) ? (string) $data['description'] : $subscription->name.' · '.Display::calendarDate($locked->period_start->format('Y-m-d')),
                'notes' => $data['notes'] ?? null, 'confirm_duplicate' => $data['confirm_duplicate'] ?? null,
            ]);
            // The whole payment is the charge itself (no interest or fees): parts must add up to the amount (Schema CHECK).
            ObligationLinks::add($transaction, 'charge_payment', 'subscription_charge_id', $locked->getKey(), $amount, $amount);
            SubscriptionLedger::refreshCharge($locked->getKey());
            $this->history->record($actor, 'subscriptions.payment_recorded', 'subscriptions', 'Subscription payment recorded', $subscription);
            $this->openDue($subscription->refresh());

            return $transaction;
        });
    }

    /** Skip a charge nothing was paid on (the renewal date moves on; no transaction). */
    public function skip(User $actor, Subscription $subscription, SubscriptionCharge $charge): void
    {
        DB::transaction(function () use ($actor, $subscription, $charge): void {
            $locked = SubscriptionCharge::query()->ownedBy($actor)->where('subscription_id', $subscription->getKey())->whereKey($charge->getKey())->lockForUpdate()->first()
                ?? throw new FinanceRuleViolation('This charge is not part of this subscription.');
            if (! in_array($locked->status, ['due', 'overdue'], true)) {
                throw new FinanceRuleViolation('Only a charge with nothing paid can be skipped.');
            }
            DB::table('subscription_charges')->where('id', $locked->getKey())->update(['status' => 'skipped', 'updated_by' => $actor->getKey(), 'updated_at' => now('UTC')]);
            SubscriptionLedger::refreshRenewal($subscription->getKey());
            $this->history->record($actor, 'subscriptions.charge_skipped', 'subscriptions', 'Renewal skipped', $subscription);
            $this->openDue($subscription->refresh());
        });
    }

    /** Pause, resume (from a chosen renewal date) or cancel. @param  array<string, mixed>  $data */
    public function changeStatus(User $actor, Subscription $subscription, string $action, array $data = []): void
    {
        DB::transaction(function () use ($actor, $subscription, $action, $data): void {
            $locked = $this->lock($actor, $subscription);
            [$from, $to, $event] = match ($action) {
                'pause' => [['active'], 'paused', 'paused'],
                'resume' => [['paused', 'cancelled'], 'active', 'resumed'],
                'cancel' => [['active', 'paused'], 'cancelled', 'cancelled'],
                default => throw new FinanceRuleViolation('Unknown action.'),
            };
            if (! in_array($locked->status, $from, true)) {
                throw new FinanceRuleViolation('This subscription is '.strtolower(self::STATUSES[$locked->status]).'.');
            }
            $locked->status = $to;
            if ($action === 'resume') {
                $open = DB::table('subscription_charges')->where('subscription_id', $locked->getKey())->whereNull('deleted_at')->whereIn('status', SubscriptionLedger::OPEN)->exists();
                $date = (string) ($data['next_renewal_date'] ?? '');
                if (! $open) {
                    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                        throw new FinanceRuleViolation('Choose the next renewal date.', 'next_renewal_date');
                    }
                    $locked->next_renewal_date = $date;
                }
            }
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->history->record($actor, 'subscriptions.'.$event, 'subscriptions', 'Subscription '.$event, $locked, ['status']);
            $this->openDue($locked->refresh());
        });
    }

    /**
     * Open the charge for the next renewal date once it is within the reminder lead time (active subscriptions
     * only). Idempotent: the unique (subscription, period start) index and the open-charge check mean a repeated
     * run, a retry or two runs at once never open a second charge for the same cycle.
     */
    public function openDue(Subscription $subscription, ?string $today = null): bool
    {
        if ($subscription->status !== 'active' || $subscription->trashed()) {
            return false;
        }
        $userId = (string) $subscription->user_id;
        $today ??= Clock::today($userId);
        $start = $subscription->next_renewal_date->format('Y-m-d');
        if ($start > Clock::addDays($today, Clock::reminderTiming($userId)['lead'])) {
            return false;
        }
        if (DB::table('subscription_charges')->where('subscription_id', $subscription->getKey())->where('period_start', $start)->exists()) {
            return false;
        }
        $now = now('UTC');
        $inserted = DB::table('subscription_charges')->insertOrIgnore([
            'id' => (string) Str::ulid(), 'user_id' => $userId, 'subscription_id' => $subscription->getKey(), 'period_start' => $start,
            'period_end' => Clock::addDays(SubscriptionLedger::nextCycle($subscription, $start), -1),
            'amount_due' => Money::normalize((string) $subscription->amount), 'amount_paid' => '0.00',
            'status' => $start < $today ? 'overdue' : 'due', 'created_by' => $userId, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $inserted > 0;
    }

    public function delete(User $actor, Subscription $subscription): void
    {
        $this->lifecycle->softDelete($actor, $subscription, 'subscriptions', 'this subscription', '', afterChange: function () use ($subscription): void {
            $row = DB::table('subscriptions')->where('id', $subscription->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
            $set = ['deleted_at' => $row->deleted_at, 'deleted_by' => $row->deleted_by, 'deletion_batch_id' => $row->deletion_batch_id, 'updated_at' => $row->deleted_at];
            $charges = DB::table('subscription_charges')->where('subscription_id', $subscription->getKey())->whereNull('deleted_at')->pluck('id')->all();
            DB::table('subscription_charges')->whereIn('id', $charges)->update($set);
            // Its payments stay as ordinary expenses; only their links go with the charges.
            DB::table('obligation_payments')->whereIn('subscription_charge_id', $charges)->whereNull('deleted_at')->update($set);
        });
    }

    public function restore(User $actor, Subscription $subscription): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $subscription, 'subscriptions', 'this subscription',
            beforeRestore: function () use ($subscription, &$batch): void {
                $batch = (string) DB::table('subscriptions')->where('id', $subscription->getKey())->value('deletion_batch_id');
                foreach (['category_id' => 'categories', 'payment_account_id' => 'accounts', 'payment_card_id' => 'cards', 'contact_id' => 'contacts'] as $column => $table) {
                    if ($subscription->{$column} && DB::table($table)->where('id', $subscription->{$column})->whereNotNull('deleted_at')->exists()) {
                        throw new FinanceRuleViolation('Restore the '.rtrim(str_replace('ies', 'y', $table), 's').' this subscription uses first.');
                    }
                }
            },
            afterChange: function () use ($subscription, &$batch): void {
                $set = ['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')];
                DB::table('subscription_charges')->where('subscription_id', $subscription->getKey())->where('deletion_batch_id', $batch)->update($set);
                DB::table('obligation_payments')->where('user_id', $subscription->user_id)->where('deletion_batch_id', $batch)->update($set);
                foreach (DB::table('subscription_charges')->where('subscription_id', $subscription->getKey())->whereNull('deleted_at')->pluck('id') as $id) {
                    SubscriptionLedger::refreshCharge((string) $id);
                }
            });
    }

    public function forceDelete(User $actor, Subscription $subscription): void
    {
        // Charges and their links are removed with it (ON DELETE CASCADE); the payments stay as ordinary expenses.
        $this->lifecycle->forceDelete($actor, $subscription, 'subscriptions', 'this subscription', ignoreUses: ['subscription_charges']);
    }

    /** @param  array<string, mixed>  $data @return array<string, mixed> */
    private function resolve(User $owner, array $data, ?Subscription $existing): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            throw new FinanceRuleViolation('Enter a name of up to 150 characters.', 'name');
        }
        $amount = Money::normalize((string) $data['amount']);
        if (Money::compare($amount, '0') <= 0) {
            throw new FinanceRuleViolation('Enter the price per billing cycle.', 'amount');
        }
        $cycle = (string) ($data['billing_cycle'] ?? '');
        if (! array_key_exists($cycle, Recurrence::BILLING_CYCLES)) {
            throw new FinanceRuleViolation('Choose how often it renews.', 'billing_cycle');
        }
        $days = $cycle === 'custom_days' ? (int) ($data['cycle_days'] ?? 0) : null;
        if ($cycle === 'custom_days' && ($days < 1 || $days > 3660)) {
            throw new FinanceRuleViolation('Enter the number of days in a cycle, from 1 to 3660.', 'cycle_days');
        }
        $date = (string) ($data['next_renewal_date'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            throw new FinanceRuleViolation('Choose the next renewal date.', 'next_renewal_date');
        }
        $category = Category::query()->ownedBy($owner)->whereKey((string) ($data['category_id'] ?? ''))->where('kind', 'expense')->first();
        if ($category === null || ($category->is_archived && $existing?->category_id !== $category->getKey())) {
            throw new FinanceRuleViolation('Choose an expense category.', 'category_id');
        }
        $contact = null;
        if (filled($data['contact_id'] ?? null)) {
            $contact = Contact::withTrashed()->ownedBy($owner)->whereKey((string) $data['contact_id'])->first();
            if ($contact === null || ($contact->trashed() && $existing?->contact_id !== $contact->getKey())) {
                throw new FinanceRuleViolation('Choose the provider from your payees.', 'contact_id');
            }
        }
        [$account, $card] = [null, null];
        if (filled($data['holding'] ?? null)) {
            [$kind, $id] = array_pad(explode(':', (string) $data['holding'], 2), 2, '');
            $account = $kind === 'account' ? Account::query()->ownedBy($owner)->whereKey($id)->first() : null;
            $card = $kind === 'card' ? Card::query()->ownedBy($owner)->whereKey($id)->first() : null;
            if ($account === null && $card === null) {
                throw new FinanceRuleViolation('Choose one of your accounts or cards.', 'holding');
            }
        }

        return [
            'name' => $name, 'contact_id' => $contact?->getKey(), 'amount' => $amount, 'billing_cycle' => $cycle, 'cycle_days' => $days,
            'next_renewal_date' => $date, 'category_id' => $category->getKey(), 'payment_account_id' => $account?->getKey(), 'payment_card_id' => $card?->getKey(),
        ];
    }

    private function lock(User $actor, Subscription $subscription): Subscription
    {
        return Subscription::query()->ownedBy($actor)->whereKey($subscription->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This subscription no longer exists.');
    }
}
