<?php

namespace App\Services\Records;

use App\Models\Account;
use App\Models\Attachment;
use App\Models\BankInstitution;
use App\Models\Budget;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Models\Emi;
use App\Models\Goal;
use App\Models\Loan;
use App\Models\Note;
use App\Models\NoteCategory;
use App\Models\Reconciliation;
use App\Models\RecurringRule;
use App\Models\Reminder;
use App\Models\Subscription;
use App\Models\Tag;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WhatIfScenario;
use App\Services\Documents\DocumentManager;
use App\Services\Finance\AccountManager;
use App\Services\Finance\BankInstitutionManager;
use App\Services\Finance\CardManager;
use App\Services\Finance\CategoryManager;
use App\Services\Finance\ContactManager;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\ReconciliationManager;
use App\Services\Finance\TransactionManager;
use App\Services\Notes\NoteCategoryManager;
use App\Services\Notes\NoteManager;
use App\Services\Notes\TagManager;
use App\Services\Obligations\EmiManager;
use App\Services\Obligations\LoanManager;
use App\Services\Obligations\RecurringManager;
use App\Services\Obligations\SubscriptionManager;
use App\Services\Planning\BudgetManager;
use App\Services\Planning\GoalManager;
use App\Services\Reminders\ReminderManager;
use App\Services\Simulator\ScenarioManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The central Recycle Bin (MRD Part 25; recycle_bin.*). One list of the owner's deleted records from every
 * module, and restore / permanent deletion one by one, in bulk, or all at once (Empty Recycle Bin).
 *
 * It has no deletion rules of its own: every action calls the module's own manager (the same code as the
 * module's Recycle Bin view), so dependency checks, balance recalculation, correction history, D-20 snapshot
 * redaction, export discarding and LinkedRecords purging all apply unchanged. A failure on one record never
 * stops the others; it is reported with the module's own message.
 *
 * Records that went to the bin as part of another record (the entries of a loan, EMI plan, subscription or
 * goal, split rows, budget lines, installments) are not listed: they come back or go with their parent.
 *
 * Retention: 60 days from deleted_at. purgeExpired() is run by `pmm:purge-recycle-bin` (a system job; no user
 * permission is involved, matrix note 9) through the same permanent deletion.
 */
final class RecycleBin
{
    public const RETENTION_DAYS = 60;

    /**
     * type => [model, label, permission module, name column, manager]. Ordered for permanent deletion:
     * records that use others come first (transactions before accounts, cards before accounts before banks).
     */
    public const TYPES = [
        'transaction' => [Transaction::class, 'Transaction', 'transactions', 'description', TransactionManager::class],
        'reconciliation' => [Reconciliation::class, 'Reconciliation', 'reconciliation', null, ReconciliationManager::class],
        'attachment' => [Attachment::class, 'Document', 'documents', 'title', DocumentManager::class],
        'note' => [Note::class, 'Note', 'notes', 'title', NoteManager::class],
        'reminder' => [Reminder::class, 'Reminder', 'reminders', 'title', ReminderManager::class],
        'budget' => [Budget::class, 'Budget', 'budgets', 'name', BudgetManager::class],
        'goal' => [Goal::class, 'Goal', 'goals', 'name', GoalManager::class],
        'subscription' => [Subscription::class, 'Subscription', 'subscriptions', 'name', SubscriptionManager::class],
        'recurring' => [RecurringRule::class, 'Recurring transaction', 'recurring', 'name', RecurringManager::class],
        'emi' => [Emi::class, 'EMI plan', 'emi', 'name', EmiManager::class],
        'loan' => [Loan::class, 'Lending or borrowing', 'loans', null, LoanManager::class],
        'scenario' => [WhatIfScenario::class, 'What If scenario', 'simulator', 'name', ScenarioManager::class],
        'card' => [Card::class, 'Card', 'cards', 'name', CardManager::class],
        'account' => [Account::class, 'Account', 'accounts', 'name', AccountManager::class],
        'bank' => [BankInstitution::class, 'Bank', 'accounts', 'name', BankInstitutionManager::class],
        'contact' => [Contact::class, 'Payee or payer', 'contacts', 'name', ContactManager::class],
        'category' => [Category::class, 'Category', 'categories', 'name', CategoryManager::class],
        'note_category' => [NoteCategory::class, 'Note category', 'notes', 'name', NoteCategoryManager::class],
        'tag' => [Tag::class, 'Tag', 'categories', 'name', TagManager::class],
    ];

    /** Parents whose entries go to the bin with them (same deletion_batch_id). */
    private const ENTRY_PARENTS = ['loans', 'emis', 'subscriptions', 'goals', 'recurring_rules', 'budgets'];

    /** The types the reader may see (module view permission). @return list<string> */
    public function visibleTypes(User $user): array
    {
        return array_values(array_filter(array_keys(self::TYPES), fn ($type) => Gate::forUser($user)->allows(self::TYPES[$type][2].'.view')));
    }

    /** One union query of the owner's deleted records: type, id, reference, name, deleted_at, deleted_by. */
    public function query(User $user, ?string $type = null, ?string $search = null, ?string $from = null, ?string $to = null): Builder
    {
        $userId = (string) $user->getKey();
        $types = $this->visibleTypes($user);
        if ($type !== null) {
            $types = array_values(array_intersect($types, [$type]));
        }
        $entryBatches = DB::query()->fromSub(
            collect(self::ENTRY_PARENTS)->map(fn ($t) => DB::table($t)->where('user_id', $userId)->whereNotNull('deleted_at')->whereNotNull('deletion_batch_id')->select('deletion_batch_id'))
                ->reduce(fn (?Builder $carry, Builder $q) => $carry ? $carry->unionAll($q) : $q), 'b')->select('deletion_batch_id');

        $parts = [];
        foreach ($types ?: ['transaction'] as $t) {
            [$model, , , $nameColumn] = self::TYPES[$t];
            $table = (new $model)->getTable();
            $q = DB::table($table.' as r')->where('r.user_id', $userId)->whereNotNull('r.deleted_at');
            $name = match ($t) {
                'loan' => "CONCAT(IF(r.direction = 'lent', 'Money lent to ', 'Money borrowed from '), COALESCE(c.name, ''))",
                'reconciliation' => "CONCAT('Statement of ', DATE_FORMAT(r.statement_date, '%d %b %Y'))",
                'transaction' => "COALESCE(NULLIF(r.description, ''), CONCAT(UPPER(LEFT(r.type, 1)), SUBSTRING(REPLACE(r.type, '_', ' '), 2)))",
                default => 'r.'.$nameColumn,
            };
            if ($t === 'loan') {
                $q->leftJoin('contacts as c', 'c.id', '=', 'r.contact_id');
            }
            if ($t === 'transaction') {
                $q->where(fn ($w) => $w->whereNull('r.deletion_batch_id')->orWhereNotIn('r.deletion_batch_id', $entryBatches));
            }
            $hasReference = ! in_array($t, ['category', 'note_category', 'tag', 'scenario', 'reconciliation'], true);
            $q->select([DB::raw("'".$t."' AS type"), 'r.id', DB::raw($hasReference ? 'r.reference' : 'NULL AS reference'), DB::raw($name.' AS name'), 'r.deleted_at']);
            if ($types === []) {
                $q->whereRaw('1 = 0');
            }
            $parts[] = $q;
        }
        $union = array_shift($parts);
        foreach ($parts as $part) {
            $union->unionAll($part);
        }
        $term = trim((string) $search);

        return DB::query()->fromSub($union, 'bin')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($term, '\\%_').'%')->orWhere('reference', 'like', '%'.addcslashes($term, '\\%_').'%')))
            ->when($from, fn ($q) => $q->where('deleted_at', '>=', $from))
            ->when($to, fn ($q) => $q->where('deleted_at', '<', $to));
    }

    public static function expiresAt(string|\DateTimeInterface $deletedAt): Carbon
    {
        return Carbon::parse($deletedAt, 'UTC')->addDays(self::RETENTION_DAYS);
    }

    /** The owner's deleted record for a "type:id" key, or null. */
    public function find(User $user, string $key): ?Model
    {
        if (preg_match('/^([a-z_]+):([0-9A-Za-z]{26})$/', $key, $m) !== 1 || ! isset(self::TYPES[$m[1]])) {
            return null;
        }
        [$model] = self::TYPES[$m[1]];

        return $model::onlyTrashed()->ownedBy($user)->whereKey($m[2])->first();
    }

    /**
     * Restore the selected records (parents first, so a record can come back with what it uses).
     *
     * @param  list<string>  $keys  "type:id"
     * @return array{done: list<string>, failed: list<array{0: string, 1: string}>}
     */
    public function restore(User $actor, array $keys): array
    {
        return $this->apply($actor, $keys, 'restore', array_reverse(array_keys(self::TYPES)));
    }

    /** @param  list<string>  $keys @return array{done: list<string>, failed: list<array{0: string, 1: string}>} */
    public function forceDelete(User $actor, array $keys): array
    {
        return $this->apply($actor, $keys, 'forceDelete', array_keys(self::TYPES));
    }

    /** Every listed record of the owner (Empty Recycle Bin). @return list<string> */
    public function allKeys(User $user): array
    {
        return $this->query($user)->get(['type', 'id'])->map(fn ($r) => $r->type.':'.$r->id)->all();
    }

    /**
     * The 60-day purge: permanent deletion of records deleted more than 60 days ago, through the same managers.
     * A record still used by another deleted record that has not expired yet is skipped and tried again later.
     *
     * @return array{deleted: int, skipped: int, users: int}
     */
    public function purgeExpired(bool $dryRun = false, ?Carbon $now = null): array
    {
        $cutoff = ($now ?? now('UTC'))->copy()->subDays(self::RETENTION_DAYS);
        $userIds = collect(self::TYPES)->map(fn ($t) => (new $t[0])->getTable())->unique()
            ->flatMap(fn ($table) => DB::table($table)->whereNotNull('deleted_at')->where('deleted_at', '<', $cutoff)->distinct()->pluck('user_id'))
            ->unique()->values();
        $totals = ['deleted' => 0, 'skipped' => 0, 'users' => 0];
        foreach ($userIds as $userId) {
            $owner = User::query()->find($userId);
            if ($owner === null) {
                continue;
            }
            $keys = $this->query($owner)->where('deleted_at', '<', $cutoff)->get(['type', 'id'])->map(fn ($r) => $r->type.':'.$r->id)->all();
            $keys = array_merge($keys, $this->hiddenExpiredKeys($owner, $cutoff, $keys));
            if ($keys === []) {
                continue;
            }
            $totals['users']++;
            if ($dryRun) {
                $totals['deleted'] += count($keys);

                continue;
            }
            $result = $this->apply($owner, $keys, 'forceDelete', array_keys(self::TYPES), system: true);
            $totals['deleted'] += count($result['done']);
            $totals['skipped'] += count($result['failed']);
        }

        return $totals;
    }

    /**
     * Expired records the owner's role cannot view are still purged by the system job (retention applies to
     * every record), so they are found here without the view filter.
     *
     * @param  list<string>  $listed
     * @return list<string>
     */
    private function hiddenExpiredKeys(User $owner, Carbon $cutoff, array $listed): array
    {
        $hidden = array_diff(array_keys(self::TYPES), $this->visibleTypes($owner));
        $keys = [];
        foreach ($hidden as $type) {
            [$model] = self::TYPES[$type];
            foreach (DB::table((new $model)->getTable())->where('user_id', $owner->getKey())->whereNotNull('deleted_at')->where('deleted_at', '<', $cutoff)->pluck('id') as $id) {
                $keys[] = $type.':'.$id;
            }
        }

        return array_values(array_diff($keys, $listed));
    }

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $order
     * @return array{done: list<string>, failed: list<array{0: string, 1: string}>}
     */
    private function apply(User $actor, array $keys, string $action, array $order, bool $system = false): array
    {
        $rank = array_flip($order);
        $parsed = [];
        foreach (array_unique($keys) as $key) {
            $type = strstr((string) $key, ':', true);
            $parsed[] = [$rank[$type] ?? PHP_INT_MAX, (string) $key];
        }
        sort($parsed);
        $done = [];
        $failed = [];
        foreach ($parsed as [, $key]) {
            $record = $this->find($actor, $key);
            $type = (string) strstr($key, ':', true);
            if ($record === null) {
                $failed[] = [$key, 'It is no longer in the Recycle Bin.'];

                continue;
            }
            $label = $this->label($type, $record);
            $ability = $action === 'restore' ? 'restore' : 'forceDelete';
            if (! $system && (! Gate::forUser($actor)->allows($action === 'restore' ? 'recycle_bin.restore' : 'recycle_bin.perm_delete') || ! Gate::forUser($actor)->allows($ability, $record))) {
                $failed[] = [$label, 'You do not have permission for this.'];

                continue;
            }
            try {
                app(self::TYPES[$type][4])->{$action}($actor, $record);
                $done[] = $label;
            } catch (FinanceRuleViolation $e) {
                $failed[] = [$label, $e->getMessage()];
            } catch (Throwable $e) {
                Log::error('Recycle Bin '.$action.' failed', ['type' => $type, 'exception' => $e::class]);
                $failed[] = [$label, 'Something went wrong. Nothing was changed for this record.'];
            }
        }

        return ['done' => $done, 'failed' => $failed];
    }

    private function label(string $type, Model $record): string
    {
        $reference = array_key_exists('reference', $record->getAttributes()) ? (string) $record->getAttribute('reference') : '';

        return $reference !== '' ? $reference : self::TYPES[$type][1];
    }
}
