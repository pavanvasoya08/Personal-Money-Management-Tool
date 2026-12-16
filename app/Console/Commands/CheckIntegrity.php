<?php

namespace App\Console\Commands;

use App\Services\Documents\DocumentManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Data and referential integrity check (Phase 14, roadmap "Data integrity"). Read-only: it never changes or
 * deletes anything and prints only counts and display references, never amounts, names or text. Balances have
 * their own check (`pmm:verify-balances --dry-run`, which this command does not repeat).
 *
 * Checks:
 * - live records that use a record in the Recycle Bin (a transaction on a deleted account, card or category;
 *   a debit card on a deleted account; a bank account of a deleted bank; a live budget line on a deleted category)
 * - polymorphic links whose target no longer exists (note links, attachments, tags)
 * - per-user reference counters behind the highest reference in use (the next number would collide)
 * - goals whose saved amount differs from their entries
 * - attachments whose file is missing from storage
 *
 * Exit code 1 when any check finds something.
 */
class CheckIntegrity extends Command
{
    protected $signature = 'pmm:check-integrity';

    protected $description = 'Report data and referential integrity problems (read-only)';

    /** prefix => table */
    private const REFERENCES = [
        'TXN' => 'transactions', 'ACC' => 'accounts', 'CRD' => 'cards', 'BNK' => 'bank_institutions', 'CON' => 'contacts', 'LND' => 'loans',
        'EMI' => 'emis', 'SUB' => 'subscriptions', 'REC' => 'recurring_rules', 'BDG' => 'budgets', 'GOL' => 'goals', 'SNP' => 'financial_snapshots',
        'NTE' => 'notes', 'ATT' => 'attachments', 'REM' => 'reminders',
    ];

    /** polymorphic type => table */
    private const TARGETS = ['transaction' => 'transactions', 'account' => 'accounts', 'card' => 'cards', 'goal' => 'goals', 'loan' => 'loans',
        'emi' => 'emis', 'subscription' => 'subscriptions', 'note' => 'notes'];

    public function handle(): int
    {
        $results = [];
        $live = fn (string $table) => DB::table($table.' as r')->whereNull('r.deleted_at');
        $usesDeleted = function (string $table, string $column, string $parent) use ($live) {
            return $live($table)->join($parent.' as p', 'p.id', '=', 'r.'.$column)->whereNotNull('p.deleted_at');
        };

        foreach ([['transactions', 'source_account_id', 'accounts'], ['transactions', 'destination_account_id', 'accounts'], ['transactions', 'source_card_id', 'cards'],
            ['transactions', 'destination_card_id', 'cards'], ['transactions', 'category_id', 'categories'], ['cards', 'linked_account_id', 'accounts'],
            ['accounts', 'bank_institution_id', 'bank_institutions']] as [$table, $column, $parent]) {
            $results['Live '.$table.' using a deleted '.rtrim($parent, 's').' ('.$column.')'] = $usesDeleted($table, $column, $parent)->pluck('r.reference')->all();
        }
        $results['Live budget lines on a deleted category'] = $live('budget_lines')->join('budgets as b', 'b.id', '=', 'r.budget_id')->whereNull('b.deleted_at')
            ->join('categories as c', 'c.id', '=', 'r.category_id')->whereNotNull('c.deleted_at')->pluck('b.reference')->unique()->values()->all();

        foreach (['note_links' => ['linkable_type', 'linkable_id', 'note_id'], 'attachments' => ['attachable_type', 'attachable_id', 'reference'], 'taggables' => ['taggable_type', 'taggable_id', 'tag_id']] as $table => [$typeColumn, $idColumn, $show]) {
            $orphans = [];
            foreach (self::TARGETS as $type => $target) {
                $orphans = array_merge($orphans, DB::table($table.' as r')->where('r.'.$typeColumn, $type)
                    ->whereNotExists(fn ($q) => $q->from($target.' as t')->whereColumn('t.id', 'r.'.$idColumn))->pluck('r.'.$show)->all());
            }
            $results[ucfirst(str_replace('_', ' ', $table)).' pointing at a record that no longer exists'] = $orphans;
        }

        $behind = [];
        foreach (self::REFERENCES as $prefix => $table) {
            $max = DB::table($table)->where('reference', 'like', $prefix.'-%')->groupBy('user_id')
                ->selectRaw('user_id, MAX(CAST(SUBSTRING(reference, 5) AS UNSIGNED)) AS top')->pluck('top', 'user_id');
            foreach ($max as $userId => $top) {
                $last = (int) DB::table('reference_sequences')->where('scope_key', $userId)->where('prefix', $prefix)->value('last_number');
                if ($last < (int) $top) {
                    $behind[] = $prefix.' counter of '.(DB::table('users')->where('id', $userId)->value('reference') ?? 'a removed account').' at '.$last.', highest in use '.$top;
                }
            }
        }
        $results['Reference counters behind the references in use'] = $behind;

        $results['Goals whose saved amount differs from their entries'] = DB::table('goals as g')->whereNull('g.deleted_at')
            ->whereRaw("g.saved_amount <> COALESCE((SELECT SUM(IF(c.direction = 'contribution', c.amount, -c.amount)) FROM goal_contributions c WHERE c.goal_id = g.id AND c.deleted_at IS NULL), 0)")
            ->pluck('g.reference')->all();

        $disk = Storage::disk(DocumentManager::DISK);
        $missing = [];
        foreach (DB::table('attachments')->select('reference', 'storage_path')->orderBy('id')->lazy(500) as $file) {
            if (! $disk->exists($file->storage_path)) {
                $missing[] = $file->reference;
            }
        }
        $results['Attachments whose file is missing'] = $missing;

        $problems = 0;
        $this->table(['Check', 'Found', 'Examples'], collect($results)->map(function (array $found, string $check) use (&$problems) {
            $problems += count($found);

            return [$check, count($found), implode(', ', array_slice($found, 0, 5)).(count($found) > 5 ? ' …' : '')];
        })->values()->all());
        $this->line($problems === 0 ? 'No integrity problems found.' : $problems.' problem(s) found. Nothing was changed.');

        return $problems === 0 ? self::SUCCESS : self::FAILURE;
    }
}
