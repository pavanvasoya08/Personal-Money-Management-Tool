<?php

namespace App\Services\Planning;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\References\ReferenceAllocator;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Budgets (BDG; MRD Part 14). A budget stores limits only: a total limit, category lines, or both. Rules:
 *
 * - Period types are those of PeriodCalculator. A repeating budget starts again each period from its first
 *   period; a custom budget has its own two dates and never repeats.
 * - Lines are expense categories of the user, each once. A line on a main category includes its
 *   subcategories, so a subcategory cannot have its own line next to its main category (it would count twice).
 * - A budget needs a total limit or at least one line. Limits are above zero.
 * - Archived budgets keep their history and stop alerting.
 *
 * Lines are rewritten on each save (the activity log records which fields changed). Lines follow their budget
 * into the Recycle Bin and back (same batch); a permanent delete removes lines and history with it.
 */
final class BudgetManager
{
    public const STATUSES = ['active' => 'Active', 'archived' => 'Archived'];

    private const MAX_LINES = 50;

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly PeriodCalculator $periods,
        private readonly BudgetFigures $figures,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(User $owner, array $data): Budget
    {
        return DB::transaction(function () use ($owner, $data): Budget {
            [$attributes, $lines] = $this->resolve($owner, $data, null);
            $budget = Budget::newForOwner($owner, $attributes);
            $budget->reference = $this->references->next($owner, 'BDG');
            $budget->created_by = $owner->getKey();
            $budget->save();
            $this->writeLines($owner, $budget, $lines);
            $this->history->record($owner, 'budgets.created', 'budgets', 'Budget created', $budget);

            return $budget->refresh();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(User $actor, Budget $budget, array $data): Budget
    {
        return DB::transaction(function () use ($actor, $budget, $data): Budget {
            $locked = Budget::query()->ownedBy($actor)->whereKey($budget->getKey())->lockForUpdate()->firstOrFail();
            [$attributes, $lines] = $this->resolve($actor, $data, $locked);
            $before = $this->lineSignature($locked);
            $locked->fill($attributes);
            $changed = array_keys($locked->getDirty());
            $locked->updated_by = $actor->getKey();
            $locked->save();
            $this->writeLines($actor, $locked, $lines);
            if ($before !== $this->lineSignature($locked)) {
                $changed[] = 'lines';
            }
            if ($changed !== []) {
                $this->history->record($actor, 'budgets.updated', 'budgets', 'Budget edited', $locked, $changed);
            }

            return $locked->refresh();
        });
    }

    public function delete(User $actor, Budget $budget): void
    {
        $this->lifecycle->softDelete($actor, $budget, 'budgets', 'this budget', '',
            afterChange: fn () => $this->moveChildren($budget, deleted: true));
    }

    public function restore(User $actor, Budget $budget): void
    {
        $batch = null;
        $this->lifecycle->restore($actor, $budget, 'budgets', 'this budget',
            beforeRestore: function () use ($actor, $budget, &$batch): void {
                $batch = DB::table('budgets')->where('id', $budget->getKey())->value('deletion_batch_id');
                $missing = DB::table('budget_lines as l')->join('categories as c', 'c.id', '=', 'l.category_id')
                    ->where('l.user_id', $actor->getKey())->where('l.budget_id', $budget->getKey())->whereNotNull('c.deleted_at')->count();
                if ($missing > 0) {
                    throw new FinanceRuleViolation('Restore the '.($missing === 1 ? 'category' : $missing.' categories').' this budget uses first.');
                }
            },
            afterChange: fn () => $this->moveChildren($budget, deleted: false, batch: $batch));
    }

    public function forceDelete(User $actor, Budget $budget): void
    {
        // Lines and period history cascade with the budget.
        $this->lifecycle->forceDelete($actor, $budget, 'budgets', 'this budget');
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array{category_id: string, limit_amount: string}>}
     */
    private function resolve(User $owner, array $data, ?Budget $existing): array
    {
        $type = (string) $data['period_type'];
        if (! array_key_exists($type, PeriodCalculator::TYPES)) {
            throw new FinanceRuleViolation('Choose how often the budget repeats.', 'period_type');
        }
        $start = (string) $data['start_date'];
        if ($type === 'custom') {
            $end = (string) ($data['end_date'] ?? '');
            if ($end === '' || $end < $start) {
                throw new FinanceRuleViolation('The end date must be on or after the start date.', 'end_date');
            }
            $repeats = false;
        } else {
            $first = $this->periods->containing($type, $start, $this->figures->fyStart((string) $owner->getKey()));
            [$start, $end] = [$first->start, $first->end];
            $repeats = ! empty($data['repeats']);
        }

        $total = filled($data['total_limit'] ?? null) ? Money::normalize((string) $data['total_limit']) : null;
        if ($total !== null && Money::compare($total, '0') <= 0) {
            throw new FinanceRuleViolation('The total limit must be greater than zero.', 'total_limit');
        }
        $lines = $this->resolveLines($owner, (array) ($data['lines'] ?? []), $existing);
        if ($total === null && $lines === []) {
            throw new FinanceRuleViolation('Set a total limit or add at least one category with its limit.', 'lines');
        }

        $status = (string) ($data['status'] ?? 'active');
        if (! array_key_exists($status, self::STATUSES)) {
            throw new FinanceRuleViolation('Choose a status.', 'status');
        }

        return [[
            'name' => trim((string) $data['name']),
            'period_type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'repeats' => $repeats,
            'total_limit' => $total,
            'alert_threshold_percent' => filled($data['alert_threshold_percent'] ?? null) ? (int) $data['alert_threshold_percent'] : null,
            'status' => $status,
        ], $lines];
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @return list<array{category_id: string, limit_amount: string}>
     */
    private function resolveLines(User $owner, array $rows, ?Budget $existing): array
    {
        $kept = $existing ? DB::table('budget_lines')->where('budget_id', $existing->getKey())->pluck('category_id')->all() : [];
        $lines = [];
        $parents = [];
        foreach (array_values($rows) as $i => $row) {
            $row = is_array($row) ? $row : [];
            $categoryId = trim((string) ($row['category_id'] ?? ''));
            $amount = trim((string) ($row['limit_amount'] ?? ''));
            if ($categoryId === '' && $amount === '') {
                continue;
            }
            $field = 'lines.'.$i;
            $category = Category::query()->ownedBy($owner)->whereKey($categoryId)->first();
            if ($category === null || $category->kind !== 'expense') {
                throw new FinanceRuleViolation('Choose one of your expense categories.', $field.'.category_id');
            }
            if ($category->is_archived && ! in_array($category->getKey(), $kept, true)) {
                throw new FinanceRuleViolation($category->name.' is archived. Choose another or unarchive it first.', $field.'.category_id');
            }
            if (isset($lines[$category->getKey()])) {
                throw new FinanceRuleViolation($category->name.' is already in this budget.', $field.'.category_id');
            }
            if (! preg_match('/^\d{1,13}(\.\d{1,2})?$/', $amount) || Money::compare($amount, '0') <= 0) {
                throw new FinanceRuleViolation('Enter a limit greater than zero, with at most two decimals.', $field.'.limit_amount');
            }
            $lines[$category->getKey()] = ['category_id' => $category->getKey(), 'limit_amount' => Money::normalize($amount), 'parent' => $category->parent_id, 'field' => $field, 'name' => $category->name];
            $parents[$category->getKey()] = true;
        }
        foreach ($lines as $line) {
            if ($line['parent'] !== null && isset($parents[$line['parent']])) {
                throw new FinanceRuleViolation($line['name'].' is already counted in its main category\'s line. Remove one of the two.', $line['field'].'.category_id');
            }
        }
        if (count($lines) > self::MAX_LINES) {
            throw new FinanceRuleViolation('A budget can have at most '.self::MAX_LINES.' categories.', 'lines');
        }

        return array_values(array_map(fn ($l) => ['category_id' => $l['category_id'], 'limit_amount' => $l['limit_amount']], $lines));
    }

    /** @param  list<array{category_id: string, limit_amount: string}>  $lines */
    private function writeLines(User $owner, Budget $budget, array $lines): void
    {
        DB::table('budget_lines')->where('user_id', $owner->getKey())->where('budget_id', $budget->getKey())->delete();
        $now = now('UTC')->format('Y-m-d H:i:s');
        foreach ($lines as $line) {
            DB::table('budget_lines')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $owner->getKey(), 'budget_id' => $budget->getKey(),
                'category_id' => $line['category_id'], 'limit_amount' => $line['limit_amount'],
                'created_by' => $owner->getKey(), 'updated_by' => $owner->getKey(), 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    private function lineSignature(Budget $budget): string
    {
        return DB::table('budget_lines')->where('budget_id', $budget->getKey())->orderBy('category_id')
            ->get(['category_id', 'limit_amount'])->map(fn ($l) => $l->category_id.'='.$l->limit_amount)->implode(',');
    }

    /** Lines follow the budget into the Recycle Bin and back (same batch). */
    private function moveChildren(Budget $budget, bool $deleted, ?string $batch = null): void
    {
        $lines = DB::table('budget_lines')->where('user_id', $budget->user_id)->where('budget_id', $budget->getKey());
        if ($deleted) {
            $parent = DB::table('budgets')->where('id', $budget->getKey())->first(['deleted_at', 'deleted_by', 'deletion_batch_id']);
            $lines->whereNull('deleted_at')->update(['deleted_at' => $parent->deleted_at, 'deleted_by' => $parent->deleted_by, 'deletion_batch_id' => $parent->deletion_batch_id, 'updated_at' => $parent->deleted_at]);
        } else {
            $lines->when($batch, fn ($q, $b) => $q->where('deletion_batch_id', $b))
                ->update(['deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC')]);
        }
    }
}
