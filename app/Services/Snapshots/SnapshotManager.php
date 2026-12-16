<?php

namespace App\Services\Snapshots;

use App\Models\FinancialSnapshot;
use App\Models\SnapshotRevision;
use App\Models\User;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Logging\ActivityLogger;
use App\Services\Obligations\Clock;
use App\Services\References\ReferenceAllocator;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Monthly financial snapshots (MRD Part 18; A1-10; D-11, D-20; Financial Calculation Rules, "Financial snapshots").
 *
 * - One snapshot per user per month (unique key). It is written only after every figure is calculated, in one
 *   transaction, so an incomplete snapshot is never stored. Creation never overwrites an existing one.
 * - Scheduled: the previous month's snapshot from 02:00 on the 5th in the user's own timezone (runDue, every
 *   15 minutes, so every timezone offset is met). A failed run is simply tried again on the next run.
 * - By the user (snapshots.create): any completed month that has none, from the data as it stands that day,
 *   generated_by = user.
 * - Frozen: nothing changes its figures except recalculate() — the owner holding snapshots.edit, one month at a
 *   time, after confirming. The full previous figures go to snapshot_revisions (append-only), the version rises,
 *   and the activity log records it.
 * - D-20: when a record is permanently deleted, lines naming it are removed from the user's snapshots; totals stay
 *   as frozen and the removal is recorded as a revision that holds no values.
 */
final class SnapshotManager
{
    /** Record types whose lines are removed from snapshots when the record is permanently deleted (D-20). */
    public const NAMED_RECORDS = ['account' => 'account', 'card' => 'card', 'loan' => 'loan', 'emi' => 'emi', 'goal' => 'goal', 'budgets' => 'budget'];

    public function __construct(
        private readonly SnapshotFigures $figures,
        private readonly ReferenceAllocator $references,
        private readonly ActivityLogger $activity,
    ) {}

    /** The user's current local month as [year, month]. */
    public static function currentMonth(string $userId): array
    {
        $today = Clock::today($userId);

        return [(int) substr($today, 0, 4), (int) substr($today, 5, 2)];
    }

    /** Whether [year, month] is a completed month for the user (before their current month). */
    public static function completed(string $userId, int $year, int $month): bool
    {
        [$y, $m] = self::currentMonth($userId);

        return $year * 12 + $month < $y * 12 + $m;
    }

    public function find(User $user, int $year, int $month): ?FinancialSnapshot
    {
        return FinancialSnapshot::query()->ownedBy($user)->where('period_year', $year)->where('period_month', $month)->first();
    }

    /** Generate the snapshot of a completed month that has none. Returns the existing one if it already exists. */
    public function generate(User $user, int $year, int $month, string $by): FinancialSnapshot
    {
        if (! self::completed((string) $user->getKey(), $year, $month)) {
            throw new FinanceRuleViolation('A snapshot can only be made for a month that has ended.', 'month');
        }
        if ($existing = $this->find($user, $year, $month)) {
            return $existing;
        }
        $built = $this->figures->build($user, $year, $month);
        $fingerprint = $this->figures->fingerprint($user, $year, $month);

        try {
            return DB::transaction(function () use ($user, $year, $month, $by, $built, $fingerprint): FinancialSnapshot {
                $snapshot = FinancialSnapshot::newForOwner($user, ['period_year' => $year, 'period_month' => $month] + $built['headline'] + [
                    'figures' => $built['figures'], 'calculation_rules_version' => SnapshotFigures::RULES_VERSION, 'source_fingerprint' => $fingerprint,
                    'generated_by' => $by, 'generated_at' => now('UTC'),
                ]);
                $snapshot->forceFill(['version' => 1, 'reference' => $this->references->next($user, 'SNP'),
                    'created_by' => $by === 'user' ? $user->getKey() : null, 'updated_by' => $by === 'user' ? $user->getKey() : null])->save();
                $this->activity->log($user, 'snapshot.created', 'snapshots', 'Financial snapshot created for '.SnapshotFigures::month($year, $month)->label,
                    $by === 'user' ? $user : null, safeReference: $snapshot->reference, recordType: 'financial_snapshots', recordId: (string) $snapshot->getKey());

                return $snapshot;
            });
        } catch (QueryException $e) {
            // Another run made it first (unique user + month): that one stands.
            if ($existing = $this->find($user, $year, $month)) {
                return $existing;
            }
            throw $e;
        }
    }

    /** Whether the month's source data no longer matches the snapshot. */
    public function sourceChanged(User $user, FinancialSnapshot $snapshot): bool
    {
        return ! hash_equals($snapshot->source_fingerprint, $this->figures->fingerprint($user, $snapshot->period_year, $snapshot->period_month));
    }

    /** Controlled recalculation by the owner (snapshots.edit), after confirming. */
    public function recalculate(User $user, FinancialSnapshot $snapshot, ?string $reason): FinancialSnapshot
    {
        if (! $snapshot->isOwnedBy($user) || ! Gate::forUser($user)->allows('snapshots.edit')) {
            abort(403);
        }
        $built = $this->figures->build($user, $snapshot->period_year, $snapshot->period_month);
        $fingerprint = $this->figures->fingerprint($user, $snapshot->period_year, $snapshot->period_month);

        return DB::transaction(function () use ($user, $snapshot, $reason, $built, $fingerprint): FinancialSnapshot {
            $locked = FinancialSnapshot::query()->whereKey($snapshot->getKey())->lockForUpdate()->firstOrFail();
            $revision = new SnapshotRevision;
            $revision->forceFill([
                'user_id' => $user->getKey(), 'snapshot_id' => $locked->getKey(), 'from_version' => $locked->version, 'to_version' => $locked->version + 1,
                'previous_figures' => self::stored($locked), 'reason' => $reason !== null && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
                'recalculated_by' => $user->getKey(), 'created_at' => now('UTC'),
            ])->save();
            $locked->forceFill($built['headline'] + ['figures' => $built['figures'], 'calculation_rules_version' => SnapshotFigures::RULES_VERSION,
                'source_fingerprint' => $fingerprint, 'version' => $locked->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->activity->log($user, 'snapshot.recalculated', 'snapshots', 'Financial snapshot recalculated (version '.$locked->version.')', $user,
                safeReference: $locked->reference, recordType: 'financial_snapshots', recordId: (string) $locked->getKey());

            return $locked;
        });
    }

    /**
     * D-20: remove lines naming a permanently deleted record from the user's snapshots. Totals stay as frozen;
     * each changed snapshot gets a revision that records the removal without any of the removed values.
     */
    public function removeRecordLines(string $userId, string $recordType, string $recordId): void
    {
        $type = self::NAMED_RECORDS[$recordType] ?? null;
        if ($type === null) {
            return;
        }
        foreach (FinancialSnapshot::query()->where('user_id', $userId)->get() as $snapshot) {
            $figures = (array) $snapshot->figures;
            $removed = 0;
            $drop = function (array $lines) use ($type, $recordId, &$removed): array {
                $kept = array_values(array_filter($lines, fn ($l) => ! (($l['type'] ?? null) === $type && (string) ($l['id'] ?? '') === $recordId)));
                $removed += count($lines) - count($kept);

                return $kept;
            };
            foreach (array_keys($figures['position']['groups'] ?? []) as $group) {
                $figures['position']['groups'][$group]['lines'] = $drop($figures['position']['groups'][$group]['lines'] ?? []);
            }
            $figures['position']['excluded'] = $drop($figures['position']['excluded'] ?? []);
            $figures['obligations']['overdue'] = $drop($figures['obligations']['overdue'] ?? []);
            $figures['planning']['budgets'] = $drop($figures['planning']['budgets'] ?? []);
            $figures['planning']['goals'] = $drop($figures['planning']['goals'] ?? []);
            if ($removed === 0) {
                continue;
            }
            DB::transaction(function () use ($snapshot, $figures, $removed, $type, $userId): void {
                $snapshot->forceFill(['figures' => $figures])->save();
                $revision = new SnapshotRevision;
                $revision->forceFill([
                    'user_id' => $userId, 'snapshot_id' => $snapshot->getKey(), 'from_version' => $snapshot->version, 'to_version' => $snapshot->version,
                    'previous_figures' => ['removed' => ['type' => $type, 'lines' => $removed]], 'reason' => 'Lines naming a permanently deleted '.$type.' were removed (D-20)',
                    'recalculated_by' => $userId, 'created_at' => now('UTC'),
                ])->save();
            });
        }
    }

    /**
     * Scheduled run: for every active user whose local time has reached 02:00 on the 5th, make last month's
     * snapshot if it does not exist. Users without the snapshots key, or with no records yet, are skipped.
     *
     * @return array{created: int, failed: int}
     */
    public function runDue(?DateTimeImmutable $nowUtc = null): array
    {
        $nowUtc ??= new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $created = 0;
        $failed = 0;
        User::query()->where('status', 'active')->orderBy('id')->chunkById(200, function ($users) use ($nowUtc, &$created, &$failed): void {
            foreach ($users as $user) {
                $local = $nowUtc->setTimezone(new DateTimeZone(Clock::timezone((string) $user->getKey())));
                if ($local < new DateTimeImmutable($local->format('Y-m-05 02:00:00'), $local->getTimezone())) {
                    continue;
                }
                $previous = $local->modify('first day of previous month');
                [$year, $month] = [(int) $previous->format('Y'), (int) $previous->format('n')];
                if ($this->find($user, $year, $month) !== null || ! Gate::forUser($user)->allows('snapshots.view') || ! $this->hasRecordsBy($user, $year, $month)) {
                    continue;
                }
                try {
                    $this->generate($user, $year, $month, 'system');
                    $created++;
                } catch (Throwable $e) {
                    // Technical log only: the user reference and error class, never figures. Retried on the next run.
                    Log::warning('Snapshot generation failed', ['user' => $user->reference ?? $user->getKey(), 'error' => $e::class]);
                    $failed++;
                }
            }
        });

        return ['created' => $created, 'failed' => $failed];
    }

    /** Whether the user had any account, card or transaction by the end of the month. */
    public function hasRecordsBy(User $user, int $year, int $month): bool
    {
        $end = SnapshotFigures::month($year, $month)->end;
        $userId = (string) $user->getKey();

        return DB::table('accounts')->where('user_id', $userId)->whereNull('deleted_at')->where('opening_balance_date', '<=', $end)->exists()
            || DB::table('cards')->where('user_id', $userId)->whereNull('deleted_at')->exists()
            || DB::table('transactions')->where('user_id', $userId)->whereNull('deleted_at')->exists();
    }

    /** The values a revision keeps: everything the snapshot showed. @return array<string, mixed> */
    public static function stored(FinancialSnapshot $s): array
    {
        return [
            'version' => $s->version, 'generated_by' => $s->generated_by, 'generated_at' => $s->generated_at?->toIso8601String(),
            'calculation_rules_version' => $s->calculation_rules_version, 'source_fingerprint' => $s->source_fingerprint,
            'headline' => ['total_income' => (string) $s->total_income, 'total_expense' => (string) $s->total_expense, 'net_savings' => (string) $s->net_savings,
                'total_assets' => (string) $s->total_assets, 'total_liabilities' => (string) $s->total_liabilities, 'net_worth' => (string) $s->net_worth],
            'figures' => $s->figures,
        ];
    }
}
