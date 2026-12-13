<?php

namespace App\Services\Finance;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Soft delete, restore and permanent delete for the Phase 6 financial records (deletion class A).
 *
 * - Delete moves the record to the Recycle Bin (deleted_at, deleted_by and a deletion_batch_id). It is
 *   blocked while non-deleted records still use it; the caller's message offers close or archive instead.
 * - Restore clears those columns; $beforeRestore can stop it (for example while the account a transaction
 *   uses is itself deleted).
 * - Permanent delete works only on a deleted record, is blocked while any record still uses it, redacts the
 *   record's history (A1-06) and then removes the row. The unified Recycle Bin screen and the 60-day purge
 *   arrive in Phase 14.
 *
 * $afterChange runs inside the same database transaction (balance recalculation).
 */
final class RecordLifecycle
{
    public function __construct(private readonly DependencyGuard $guard, private readonly FinanceHistory $history) {}

    /** @param  list<string>  $ignoreUses  using tables that may keep pointing at a record in the Recycle Bin */
    public function softDelete(User $actor, Model $record, string $module, string $noun, string $whenInUse, ?Closure $afterChange = null, array $ignoreUses = []): void
    {
        DB::transaction(function () use ($actor, $record, $module, $noun, $whenInUse, $afterChange, $ignoreUses): void {
            $this->lockRow($record);
            if ($record->getAttribute('deleted_at') !== null) {
                throw new FinanceRuleViolation(ucfirst($noun).' is already in the Recycle Bin.');
            }
            $uses = $this->guard->uses($record->getTable(), (string) $record->getAttribute('user_id'), (string) $record->getKey(), ignoreTables: $ignoreUses);
            if ($uses !== []) {
                throw new FinanceRuleViolation(ucfirst($noun).' is still used by '.DependencyGuard::describe($uses).'. '.$whenInUse);
            }
            $now = now('UTC');
            DB::table($record->getTable())->where('id', $record->getKey())->where('user_id', $record->getAttribute('user_id'))->update([
                'deleted_at' => $now, 'deleted_by' => $actor->getKey(), 'deletion_batch_id' => (string) Str::ulid(), 'updated_at' => $now, 'updated_by' => $actor->getKey(),
            ]);
            if ($afterChange) {
                $afterChange();
            }
            $this->history->record($actor, $module.'.deleted', $module, ucfirst($noun).' moved to the Recycle Bin', $record);
        });
    }

    public function restore(User $actor, Model $record, string $module, string $noun, ?Closure $beforeRestore = null, ?Closure $afterChange = null): void
    {
        DB::transaction(function () use ($actor, $record, $module, $noun, $beforeRestore, $afterChange): void {
            $this->lockRow($record);
            if ($record->getAttribute('deleted_at') === null) {
                throw new FinanceRuleViolation(ucfirst($noun).' is not in the Recycle Bin.');
            }
            if ($beforeRestore) {
                $beforeRestore();
            }
            DB::table($record->getTable())->where('id', $record->getKey())->where('user_id', $record->getAttribute('user_id'))->update([
                'deleted_at' => null, 'deleted_by' => null, 'deletion_batch_id' => null, 'updated_at' => now('UTC'), 'updated_by' => $actor->getKey(),
            ]);
            if ($afterChange) {
                $afterChange();
            }
            $this->history->record($actor, $module.'.restored', $module, ucfirst($noun).' restored from the Recycle Bin', $record);
        });
    }

    /**
     * @param  list<string>  $ignoreUses  child tables removed with the record (ON DELETE CASCADE), such as split rows
     * @param  Closure|null  $beforeRedact  runs after the checks, before the history is redacted (correction history)
     */
    public function forceDelete(User $actor, Model $record, string $module, string $noun, ?Closure $afterChange = null, array $ignoreUses = [], ?Closure $beforeRedact = null): void
    {
        DB::transaction(function () use ($actor, $record, $module, $noun, $afterChange, $ignoreUses, $beforeRedact): void {
            $this->lockRow($record);
            if ($record->getAttribute('deleted_at') === null) {
                throw new FinanceRuleViolation('Move '.$noun.' to the Recycle Bin before deleting it permanently.');
            }
            $uses = $this->guard->uses($record->getTable(), (string) $record->getAttribute('user_id'), (string) $record->getKey(), includeDeleted: true, ignoreTables: $ignoreUses);
            if ($uses !== []) {
                throw new FinanceRuleViolation(ucfirst($noun).' cannot be deleted permanently while '.DependencyGuard::describe($uses).' (including ones in the Recycle Bin) still use it.');
            }
            // Logged first, then redacted together with the earlier history: what remains is the event,
            // the reference, the actor and the time (A1-06).
            $this->history->record($actor, $module.'.permanently_deleted', $module, ucfirst($noun).' deleted permanently', $record);
            if ($beforeRedact) {
                $beforeRedact();
            }
            $this->history->redact($record);
            try {
                DB::table($record->getTable())->where('id', $record->getKey())->where('user_id', $record->getAttribute('user_id'))->delete();
            } catch (QueryException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1451) {
                    throw new FinanceRuleViolation(ucfirst($noun).' is still linked to other records and cannot be deleted permanently.');
                }
                throw $e;
            }
            if ($afterChange) {
                $afterChange();
            }
        });
    }

    private function lockRow(Model $record): void
    {
        $row = DB::table($record->getTable())->where('id', $record->getKey())->where('user_id', $record->getAttribute('user_id'))->lockForUpdate()->first(['deleted_at']);
        if ($row === null) {
            throw new FinanceRuleViolation('This record no longer exists.');
        }
        $record->setAttribute('deleted_at', $row->deleted_at);
    }
}
