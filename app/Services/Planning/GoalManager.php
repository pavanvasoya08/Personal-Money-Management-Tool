<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\Goal;
use App\Models\GoalContribution;
use App\Models\User;
use App\Notifications\Planning\PlanningEmail;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Finance\TransactionManager;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use App\Support\UserTime;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Financial goals (GOL; MRD Part 14; Financial Calculation Rules, Financial goals).
 *
 * - saved = contributions − withdrawals (non-deleted); remaining = max(target − saved, 0); progress =
 *   saved ÷ target × 100. A withdrawal cannot take saved below zero.
 * - A contribution only earmarks money: it is never income or expense and never adds to net worth. When money
 *   also moves to (or from) the goal's linked account, that movement is recorded as an ordinary transfer
 *   (TXN) and linked to the contribution.
 * - When saved first reaches the target the goal becomes achieved and a dashboard notification goes out, plus
 *   an email unless the user turned goal-achieved emails off (D-12). Falling below the target makes it active
 *   again.
 * - Needed per month = remaining ÷ whole months left until the target date (only while the date is ahead;
 *   less than a whole month left counts as one).
 */
final class GoalManager
{
    public const TYPE = 'goal_achieved';

    public const DIRECTIONS = ['contribution' => 'Add money', 'withdrawal' => 'Take money out'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly TransactionManager $transactions,
        private readonly DashboardNotifier $notifier,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): Goal
    {
        return DB::transaction(function () use ($owner, $data): Goal {
            $goal = Goal::newForOwner($owner, $this->resolve($owner, $data, null) + ['status' => 'active']);
            $goal->reference = $this->references->next($owner, 'GOL');
            $goal->saved_amount = '0.00';
            $goal->created_by = $owner->getKey();
            $goal->save();
            $this->history->record($owner, 'goals.created', 'goals', 'Goal created', $goal);

            return $goal->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, Goal $goal, array $data): Goal
    {
        return DB::transaction(function () use ($actor, $goal, $data): Goal {
            $locked = $this->lock($actor, $goal);
            $locked->fill($this->resolve($actor, $data, $locked));
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->refreshSaved($actor, $locked);
            if ($changed !== []) {
                $this->history->record($actor, 'goals.updated', 'goals', 'Goal edited', $locked, $changed);
            }

            return $locked->refresh();
        });
    }

    /**
     * Add money to a goal or take money out of it.
     *
     * @param  array<string, mixed>  $data  direction, amount, occurred_at (local), note, move_money, account (account:<id>)
     */
    public function contribute(User $actor, Goal $goal, array $data): GoalContribution
    {
        return DB::transaction(function () use ($actor, $goal, $data): GoalContribution {
            $locked = $this->lock($actor, $goal);
            $direction = (string) $data['direction'];
            if (! array_key_exists($direction, self::DIRECTIONS)) {
                throw new FinanceRuleViolation('Choose whether money is added or taken out.', 'direction');
            }
            $amount = Money::normalize((string) $data['amount']);
            if (Money::compare($amount, '0') <= 0) {
                throw new FinanceRuleViolation('Enter an amount greater than zero.', 'amount');
            }
            $saved = $this->savedFor($actor, $locked);
            if ($direction === 'withdrawal' && Money::compare($amount, $saved) > 0) {
                throw new FinanceRuleViolation('Only '.Money::format($saved).' is saved for this goal.', 'amount');
            }
            $tz = $this->timezone($actor);
            $occurredLocal = str_replace('T', ' ', (string) $data['occurred_at']);
            $occurred = UserTime::toUtc($occurredLocal, $tz)->format('Y-m-d H:i:s');

            $transactionId = null;
            if (! empty($data['move_money'])) {
                $transactionId = $this->recordTransfer($actor, $locked, $direction, $amount, $occurredLocal, (string) ($data['account'] ?? ''));
            }

            $contribution = GoalContribution::newForOwner($actor, [
                'goal_id' => $locked->getKey(), 'direction' => $direction, 'amount' => $amount, 'occurred_at' => $occurred,
                'transaction_id' => $transactionId, 'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
            ]);
            $contribution->created_by = $actor->getKey();
            $contribution->save();

            $this->refreshSaved($actor, $locked);
            $this->history->record($actor, 'goals.'.$direction.'_added', 'goals', $direction === 'contribution' ? 'Money added to a goal' : 'Money taken out of a goal', $locked);

            return $contribution;
        });
    }

    /** Remove one contribution or withdrawal (its linked transfer, if any, stays in Transactions). */
    public function removeContribution(User $actor, Goal $goal, string $contributionId): void
    {
        DB::transaction(function () use ($actor, $goal, $contributionId): void {
            $locked = $this->lock($actor, $goal);
            $row = GoalContribution::query()->ownedBy($actor)->where('goal_id', $locked->getKey())->whereKey($contributionId)->first()
                ?? throw new FinanceRuleViolation('This entry no longer exists.');
            if ($row->direction === 'contribution' && Money::compare(Money::subtract($this->savedFor($actor, $locked), (string) $row->amount), '0') < 0) {
                throw new FinanceRuleViolation('Removing it would leave less than nothing saved. Remove a later withdrawal first.');
            }
            DB::table('goal_contributions')->where('user_id', $actor->getKey())->where('id', $row->getKey())->delete();
            $this->refreshSaved($actor, $locked);
            $this->history->record($actor, 'goals.'.$row->direction.'_removed', 'goals', 'Goal entry removed', $locked);
        });
    }

    public function delete(User $actor, Goal $goal): void
    {
        $this->lifecycle->softDelete($actor, $goal, 'goals', 'this goal', '', afterChange: function () use ($goal): void {
            $parent = DB::table('goals')->where('id', $goal->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
            DB::table('goal_contributions')->where('user_id', $goal->user_id)->where('goal_id', $goal->getKey())->whereNull('deleted_at')
                ->update(['deleted_at' => $parent->deleted_at, 'deleted_by' => $parent->deleted_by, 'deletion_batch_id' => $parent->deletion_batch_id, 'updated_at' => $parent->deleted_at]);
        });
    }

    public function restore(User $actor, Goal $goal): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $goal, 'goals', 'this goal',
            beforeRestore: function () use ($actor, $goal, &$batch): void {
                $batch = DB::table('goals')->where('id', $goal->getKey())->value('deletion_batch_id');
                if ($goal->linked_account_id && ! Account::query()->ownedBy($actor)->whereKey($goal->linked_account_id)->exists()) {
                    throw new FinanceRuleViolation('Restore the linked account first.');
                }
            },
            afterChange: function () use ($actor, $goal, &$batch): void {
                DB::table('goal_contributions')->where('user_id', $actor->getKey())->where('goal_id', $goal->getKey())
                    ->when($batch, fn ($q, $b) => $q->where('deletion_batch_id', $b))
                    ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
            });
    }

    public function forceDelete(User $actor, Goal $goal): void
    {
        // Contributions cascade with the goal; linked transfers stay in Transactions.
        $this->lifecycle->forceDelete($actor, $goal, 'goals', 'this goal');
    }

    /**
     * Figures for display.
     *
     * @return array{target: string, saved: string, remaining: string, progress: string, bar: int, months_left: ?int, per_month: ?string}
     */
    public function figures(Goal $goal): array
    {
        $target = Money::normalize((string) $goal->target_amount);
        $saved = Money::normalize((string) $goal->saved_amount);
        $remaining = Money::compare($saved, $target) >= 0 ? '0.00' : Money::subtract($target, $saved);
        $m = BudgetFigures::measure($target, $saved);

        $months = null;
        $perMonth = null;
        if ($goal->target_date !== null) {
            $today = new DateTimeImmutable(UserTime::toLocal(now('UTC'), $this->timezone((string) $goal->user_id))->format('Y-m-d'));
            $months = self::wholeMonthsBetween($today, new DateTimeImmutable($goal->target_date->format('Y-m-d')));
            if ($months !== null && Money::compare($remaining, '0') > 0) {
                $perMonth = Money::fromPaise(intdiv(Money::paise($remaining) * 2 + $months, $months * 2));
            }
        }

        return ['target' => $target, 'saved' => $saved, 'remaining' => $remaining, 'progress' => $m['progress'], 'bar' => $m['bar'], 'months_left' => $months, 'per_month' => $perMonth];
    }

    /** Whole months from $from to $to (at least 1 while $to is ahead), or null when $to is not ahead. */
    public static function wholeMonthsBetween(DateTimeImmutable $from, DateTimeImmutable $to): ?int
    {
        if ($to <= $from) {
            return null;
        }
        $months = ((int) $to->format('Y') - (int) $from->format('Y')) * 12 + ((int) $to->format('n') - (int) $from->format('n'));
        if ((int) $to->format('j') < (int) $from->format('j')) {
            $months--;
        }

        return max(1, $months);
    }

    /** @return array<string, mixed> */
    private function resolve(User $owner, array $data, ?Goal $existing): array
    {
        $target = Money::normalize((string) $data['target_amount']);
        if (Money::compare($target, '0') <= 0) {
            throw new FinanceRuleViolation('The target must be greater than zero.', 'target_amount');
        }
        $accountId = null;
        if (filled($data['linked_account_id'] ?? null)) {
            $account = Account::query()->ownedBy($owner)->whereKey((string) $data['linked_account_id'])->first();
            if ($account === null || ($account->status === 'closed' && $existing?->linked_account_id !== $account->getKey())) {
                throw new FinanceRuleViolation('Choose one of your open accounts, or none.', 'linked_account_id');
            }
            $accountId = $account->getKey();
        }

        return [
            'name' => trim((string) $data['name']),
            'target_amount' => $target,
            'target_date' => filled($data['target_date'] ?? null) ? (string) $data['target_date'] : null,
            'linked_account_id' => $accountId,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    /** A transfer between the goal's linked account and another account, recorded through the transaction rules. */
    private function recordTransfer(User $actor, Goal $goal, string $direction, string $amount, string $occurredLocal, string $other): string
    {
        if ($goal->linked_account_id === null) {
            throw new FinanceRuleViolation('Link an account to this goal first, or record the amount without moving money.', 'move_money');
        }
        [$kind, $id] = array_pad(explode(':', $other, 2), 2, '');
        if ($kind !== 'account' || $id === $goal->linked_account_id) {
            throw new FinanceRuleViolation('Choose the other account the money moves '.($direction === 'contribution' ? 'from' : 'to').'.', 'account');
        }
        [$from, $to] = $direction === 'contribution' ? [$other, 'account:'.$goal->linked_account_id] : ['account:'.$goal->linked_account_id, $other];

        try {
            $transfer = $this->transactions->create($actor, [
                'type' => 'transfer', 'status' => 'completed', 'occurred_at' => $occurredLocal, 'amount' => $amount,
                'from' => $from, 'to' => $to, 'description' => ($direction === 'contribution' ? 'Goal: ' : 'From goal: ').$goal->name,
                'confirm_duplicate' => true,
            ]);
        } catch (FinanceRuleViolation $e) {
            throw new FinanceRuleViolation($e->getMessage(), $e->field === 'from' || $e->field === 'to' ? 'account' : ($e->field === 'occurred_at' ? 'occurred_at' : 'account'));
        }

        return $transfer->getKey();
    }

    /** Recalculate saved_amount and the status; notify when the target is first reached. */
    private function refreshSaved(User $actor, Goal $goal): void
    {
        $saved = $this->savedFor($actor, $goal);
        $achieved = Money::compare($saved, (string) $goal->target_amount) >= 0;
        $was = $goal->status;
        DB::table('goals')->where('id', $goal->getKey())->update(['saved_amount' => $saved, 'status' => $achieved ? 'achieved' : 'active', 'updated_at' => now('UTC')]);

        if ($achieved && $was !== 'achieved') {
            $url = route('workspace.goals.show', $goal->reference);
            $message = "You have reached your goal {$goal->name}.";
            $this->notifier->notify($actor, self::TYPE, ['kind' => self::TYPE, 'title' => 'Goal achieved: '.$goal->name, 'message' => $message, 'url' => $url, 'goal_id' => $goal->getKey()]);
            $email = DB::table('user_settings')->where('user_id', $actor->getKey())->value('email_goal_achieved');
            if ($email === null || (bool) $email) {
                $actor->notify(new PlanningEmail(self::TYPE, 'Goal achieved: '.$goal->name, $message, $url));
            }
        }
        $goal->status = $achieved ? 'achieved' : 'active';
        $goal->saved_amount = $saved;
    }

    private function savedFor(User $actor, Goal $goal): string
    {
        $row = DB::table('goal_contributions')->where('user_id', $actor->getKey())->where('goal_id', $goal->getKey())->whereNull('deleted_at')
            ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'contribution' THEN amount ELSE -amount END), 0) AS saved")->first();

        return Money::normalize((string) $row->saved);
    }

    private function lock(User $actor, Goal $goal): Goal
    {
        return Goal::query()->ownedBy($actor)->whereKey($goal->getKey())->lockForUpdate()->first()
            ?? throw new FinanceRuleViolation('This goal no longer exists.');
    }

    private function timezone(User|string $user): string
    {
        $id = $user instanceof User ? (string) $user->getKey() : $user;

        return (string) (DB::table('user_settings')->where('user_id', $id)->value('timezone') ?: config('pmm.default_user_timezone'));
    }
}
