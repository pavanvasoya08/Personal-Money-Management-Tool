<?php

namespace App\Services\Exports;

use App\Jobs\GenerateExport;
use App\Models\Export;
use App\Models\User;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Logging\ActivityLogger;
use App\Services\Planning\DashboardNotifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Background exports (R-8; Schema, `exports`):
 *
 * - request(): checks `<module>.export`, stores the report type, format and period parameters only (never
 *   figures or names), status queued, and queues GenerateExport after the database commit
 * - generate(): runs in the queue worker; re-checks the owner and permission, builds the document from the
 *   report service, writes it under a random name on the private disk, marks it ready and available for exactly
 *   24 hours (expires_at = ready_at + 24 h, enforced by a CHECK constraint), adds one dashboard notification
 *   ("export ready", U-5: dashboard only) and logs `report_exported` with the safe reference `<type>.<format>`
 * - a file is downloaded only by its owner, while ready and unexpired, with the export permission still held
 * - expire(): hourly; deletes expired files and marks them expired. discardUnexpired(): when the user
 *   permanently deletes any record, every unexpired file of theirs is deleted, as it may hold the deleted values
 *
 * Exports never change a financial record.
 */
final class Exporter
{
    public const DISK = 'local';

    public const DIRECTORY = 'exports';

    public const NOTIFICATION = 'export_ready';

    public function __construct(private readonly ActivityLogger $activity, private readonly DashboardNotifier $notifier) {}

    public function request(User $user, string $type, string $format, array $input): Export
    {
        if (! array_key_exists($type, ReportDocuments::TYPES) || ! array_key_exists($format, ReportDocuments::FORMATS)) {
            throw new FinanceRuleViolation('Choose a report and a file format.');
        }
        [$module] = ReportDocuments::TYPES[$type];
        if (! Gate::forUser($user)->allows($module.'.export')) {
            abort(403);
        }

        return DB::transaction(function () use ($user, $type, $format, $input, $module): Export {
            $export = Export::newForOwner($user, ['module' => $module, 'report_type' => $type, 'format' => $format, 'status' => 'queued', 'parameters' => ReportDocuments::parameters($type, $input)]);
            $export->forceFill(['created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $export->save();
            GenerateExport::dispatch((string) $export->getKey())->afterCommit();

            return $export;
        });
    }

    /** Build the file for a queued export (queue worker). Safe to run twice: only a queued export is built. */
    public function generate(string $exportId): void
    {
        $export = Export::query()->find($exportId);
        if ($export === null || $export->status !== 'queued') {
            return;
        }
        $user = User::query()->find($export->user_id);
        if ($user === null || ! Gate::forUser($user)->allows($export->module.'.export')) {
            $export->forceFill(['status' => 'failed'])->save();

            return;
        }

        $path = self::DIRECTORY.'/'.Str::lower((string) Str::ulid()).'.'.$export->format;
        $disk = Storage::disk(self::DISK);
        $disk->makeDirectory(self::DIRECTORY);
        try {
            $document = app(ReportDocuments::class)->build($user, $export->report_type, (array) $export->parameters);
            app(ExportWriter::class)->write($document, $export->format, $disk->path($path));
        } catch (Throwable $e) {
            $disk->delete($path);
            // Technical log only: the export id and the error class, never parameters or figures.
            Log::warning('Export failed', ['export' => $export->getKey(), 'error' => $e::class]);
            throw $e;
        }

        $claimed = DB::transaction(function () use ($export, $user, $path, $disk): bool {
            $locked = Export::query()->whereKey($export->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== 'queued') {
                return false;
            }
            $ready = now('UTC')->startOfSecond();
            $locked->forceFill([
                'status' => 'ready', 'storage_path' => $path, 'size_bytes' => (int) $disk->size($path), 'ready_at' => $ready,
                'expires_at' => $ready->copy()->addHours(24), 'ready_notified_at' => $ready, 'updated_by' => $user->getKey(),
            ])->save();
            $label = ReportDocuments::TYPES[$locked->report_type][1];
            $this->notifier->notify($user, self::NOTIFICATION, [
                'kind' => self::NOTIFICATION, 'key' => 'export:'.$locked->getKey(), 'title' => 'Your export is ready',
                'message' => $label.' ('.ReportDocuments::FORMATS[$locked->format].') can be downloaded for 24 hours.', 'url' => route('workspace.exports.index'),
            ]);
            $this->activity->log($user, 'report_exported', $locked->module, $label.' exported as '.ReportDocuments::FORMATS[$locked->format], $user,
                adminVisible: true, safeReference: $locked->report_type.'.'.$locked->format, recordType: 'export', recordId: (string) $locked->getKey());

            return true;
        });
        if (! $claimed) {
            $disk->delete($path);
        }
    }

    public function failed(string $exportId): void
    {
        Export::query()->whereKey($exportId)->where('status', 'queued')->update(['status' => 'failed', 'updated_at' => now('UTC')]);
    }

    /** Whether $user may download $export now. */
    public static function downloadable(User $user, Export $export): bool
    {
        return $export->isOwnedBy($user) && $export->status === 'ready' && $export->storage_path !== null && $export->file_deleted_at === null
            && $export->expires_at !== null && $export->expires_at->isFuture() && Gate::forUser($user)->allows($export->module.'.export');
    }

    /** Delete expired files and mark them expired (hourly). @return int files removed */
    public function expire(): int
    {
        $count = 0;
        Export::query()->where('status', 'ready')->where('expires_at', '<=', now('UTC'))->orderBy('expires_at')->chunkById(200, function ($exports) use (&$count): void {
            foreach ($exports as $export) {
                $this->deleteFile($export, 'expired');
                $count++;
            }
        });

        return $count;
    }

    /** Permanent deletion of any record: delete every unexpired export file of the user (Schema, `exports`). */
    public function discardUnexpired(string $userId): void
    {
        foreach (Export::query()->where('user_id', $userId)->whereIn('status', ['ready', 'queued'])->get() as $export) {
            $this->deleteFile($export, 'expired');
        }
    }

    private function deleteFile(Export $export, string $status): void
    {
        if ($export->storage_path) {
            Storage::disk(self::DISK)->delete($export->storage_path);
        }
        $export->forceFill(['status' => $status, 'file_deleted_at' => $export->storage_path ? now('UTC') : null, 'storage_path' => null])->save();
    }
}
