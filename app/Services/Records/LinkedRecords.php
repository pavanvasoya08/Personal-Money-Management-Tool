<?php

namespace App\Services\Records;

use App\Services\Documents\DocumentManager;
use App\Services\Reminders\ReminderEngine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 13 records that hang off other records: note links, attachments and reminders. Permanent deletion of a
 * record removes every financial detail linked to it (A1-06), so FinanceHistory::redact() calls purge() for each
 * permanently deleted record, inside the same database transaction:
 *
 * - links from notes to it, and the files attached to it (the files leave the disk once the deletion commits)
 * - the reminders made for it or for its installments, charges or occurrences, with their dashboard notifications
 * - for a note or a transaction: its tags; for a reminder: its dashboard notifications; for an attachment: its file
 *
 * Soft deletion changes none of this: a record in the Recycle Bin keeps its notes and files.
 */
final class LinkedRecords
{
    /** record type (morph alias or table) => [reminder column, child table, child foreign key] */
    private const REMINDER_SOURCES = [
        'emi' => ['emi_installment_id', 'emi_installments', 'emi_id'],
        'subscription' => ['subscription_charge_id', 'subscription_charges', 'subscription_id'],
        'recurring_rules' => ['recurring_occurrence_id', 'recurring_occurrences', 'recurring_rule_id'],
        'loan' => ['loan_id', null, null],
        'card' => ['card_id', null, null],
    ];

    public function purge(string $userId, string $type, string $id): void
    {
        DB::table('note_links')->where('user_id', $userId)->where('linkable_type', $type)->where('linkable_id', $id)->delete();

        $files = DB::table('attachments')->where('user_id', $userId)->where('attachable_type', $type)->where('attachable_id', $id)->pluck('storage_path')->all();
        DB::table('attachments')->where('user_id', $userId)->where('attachable_type', $type)->where('attachable_id', $id)->delete();
        if ($type === 'attachments') {
            $files[] = DB::table('attachments')->where('id', $id)->where('user_id', $userId)->value('storage_path');
        }
        $this->deleteFilesAfterCommit($files);

        if ($type === 'note' || $type === 'transaction') {
            DB::table('taggables')->where('user_id', $userId)->where('taggable_type', $type)->where('taggable_id', $id)->delete();
        }
        if ($type === 'reminders') {
            $this->forgetReminders($userId, [$id]);
        }
        if (isset(self::REMINDER_SOURCES[$type])) {
            [$column, $child, $foreign] = self::REMINDER_SOURCES[$type];
            $sources = $child === null ? [$id] : DB::table($child)->where('user_id', $userId)->where($foreign, $id)->pluck('id')->all();
            $this->forgetSources($userId, $column, $sources);
        }
    }

    /** Remove the reminders that point at these source rows (before the rows themselves are deleted). @param  list<string>  $sourceIds */
    public function forgetSources(string $userId, string $column, array $sourceIds): void
    {
        if ($sourceIds === [] || ! array_key_exists($column, ReminderEngine::SOURCES)) {
            return;
        }
        $ids = DB::table('reminders')->where('user_id', $userId)->whereIn($column, $sourceIds)->pluck('id')->all();
        $this->forgetReminders($userId, $ids);
        DB::table('reminders')->where('user_id', $userId)->whereIn('id', $ids)->delete();
    }

    /**
     * The dashboard notifications of these reminders (they name the payment item). The sending log in
     * reminder_dispatches is append-only and holds no financial detail (stage, channel, date), so it stays until the
     * retention or account-deletion job removes it.
     *
     * @param  list<string>  $reminderIds
     */
    public function forgetReminders(string $userId, array $reminderIds): void
    {
        if ($reminderIds === []) {
            return;
        }
        DB::table('notifications')->where('notifiable_type', 'user')->where('notifiable_id', $userId)
            ->where('type', ReminderEngine::TYPE)->whereIn('data->reminder', $reminderIds)->delete();
    }

    /** @param  list<?string>  $paths */
    private function deleteFilesAfterCommit(array $paths): void
    {
        $paths = array_values(array_filter($paths));
        if ($paths !== []) {
            DB::afterCommit(fn () => Storage::disk(DocumentManager::DISK)->delete($paths));
        }
    }
}
