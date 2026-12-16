<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\Exports\Exporter;
use App\Services\Logging\ActivityLogger;
use App\Services\Records\LinkedRecords;
use App\Services\Snapshots\SnapshotManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Owner activity for financial records (My activity). Never admin-visible (Matrix: financial activity rows
 * are not shown to Admins), and never carries amounts or text the user typed: only the event, the record's
 * reference and the names of the fields that changed.
 */
final class FinanceHistory
{
    public function __construct(private readonly ActivityLogger $activity) {}

    /** @param  list<string>  $changedFields */
    public function record(User $actor, string $event, string $module, string $description, Model $record, array $changedFields = []): void
    {
        $this->activity->log(
            owner: (string) $record->getAttribute('user_id'),
            event: $event,
            module: $module,
            description: $description,
            actor: $actor,
            adminVisible: false,
            recordType: $this->recordType($record),
            recordId: (string) $record->getKey(),
            // Categories have no display reference (strict models refuse a missing attribute).
            recordReference: array_key_exists('reference', $record->getAttributes()) ? $record->getAttribute('reference') : null,
            changes: $changedFields === [] ? null : ['fields' => array_values($changedFields)],
        );
    }

    /**
     * Permanent deletion step 2 (A1-06): remove the stored change details and record id from this record's
     * history (activity and, for transactions, correction history); the reference, event, actor and time stay.
     */
    public function redact(Model $record): void
    {
        DB::statement('CALL pmm_redact_record_history(?, ?, ?)', [
            (string) $record->getAttribute('user_id'), $this->recordType($record), (string) $record->getKey(),
        ]);
        // Unexpired export files may hold the deleted values: all of the user's are deleted (Schema, `exports`).
        $userId = (string) $record->getAttribute('user_id');
        // Phase 13: note links, attached files and reminders that belong to the record go with it.
        app(LinkedRecords::class)->purge($userId, $this->recordType($record), (string) $record->getKey());
        // D-20: lines naming the record are removed from the user's frozen snapshots; totals stay.
        $type = $this->recordType($record);
        $id = (string) $record->getKey();
        DB::afterCommit(function () use ($userId, $type, $id): void {
            app(Exporter::class)->discardUnexpired($userId);
            app(SnapshotManager::class)->removeRecordLines($userId, $type, $id);
        });
    }

    private function recordType(Model $record): string
    {
        // The morph alias where one exists (transaction, account, card…); getMorphClass() would throw for the
        // others because the morph map is enforced, so they use their table name.
        $alias = array_search($record::class, (array) config('pmm.morph_map'), true);

        return is_string($alias) ? $alias : $record->getTable();
    }
}
