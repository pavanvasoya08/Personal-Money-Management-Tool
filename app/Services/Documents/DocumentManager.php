<?php

namespace App\Services\Documents;

use App\Models\Attachment;
use App\Models\User;
use App\Services\Finance\FinanceHistory;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\RecordLifecycle;
use App\Services\Logging\ActivityLogger;
use App\Services\Records\RecordTargets;
use App\Services\References\ReferenceAllocator;
use App\Support\AppSettings;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Attachments and the Financial Documents library (MRD Parts 14 and 22; Schema `attachments`, ATT).
 *
 * - Files go to the private disk (storage/app/private/documents/<user>/), under a random name, never the
 *   original filename, and are served only through the ownership-checked download route, always as a download
 *   (images may also be previewed inline) with nosniff.
 * - The type is read from the file's content, not its name: PDF, JPEG, PNG and WebP only. The size limit is the
 *   Application Setting documents.max_size_kb. A SHA-256 is stored for integrity and to spot duplicates.
 * - A file is attached to one of the owner's records (resolved by RecordTargets) or is a standalone document; it
 *   shows in the Financial Documents library when is_financial_document is set (always for standalone files).
 * - Recycle Bin: the file stays on disk until permanent deletion, which removes it (LinkedRecords). Files attached to
 *   a record are removed when that record is deleted permanently.
 * - Uploads, changes and downloads are in the owner's activity log by reference only, never the contents;
 *   downloads also reach the administrators' activity view as event and file type (MRD Part 24).
 */
final class DocumentManager
{
    public const DISK = 'local';

    /** content type => extension */
    public const MIME_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public const DOCUMENT_TYPES = ['receipt' => 'Receipt', 'invoice' => 'Invoice', 'statement' => 'Statement', 'agreement' => 'Agreement', 'tax' => 'Tax document', 'warranty' => 'Warranty', 'other' => 'Other'];

    public function __construct(
        private readonly ReferenceAllocator $references,
        private readonly FinanceHistory $history,
        private readonly RecordLifecycle $lifecycle,
        private readonly RecordTargets $targets,
    ) {}

    public static function maxKilobytes(): int
    {
        return max(256, AppSettings::int('documents.max_size_kb'));
    }

    /** @return array{0: Attachment, 1: ?string} the new attachment and the reference of an identical file already kept, if any */
    public function store(User $owner, UploadedFile $file, array $data): array
    {
        if (! $file->isValid()) {
            throw new FinanceRuleViolation('The file did not upload completely. Try again.', 'file');
        }
        if ($file->getSize() > self::maxKilobytes() * 1024) {
            throw new FinanceRuleViolation('The file is larger than '.self::maxKilobytes().' KB.', 'file');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! array_key_exists($mime, self::MIME_TYPES)) {
            throw new FinanceRuleViolation('Choose a PDF, JPEG, PNG or WebP file.', 'file');
        }

        $target = null;
        if (filled($data['attach_to'] ?? null)) {
            $target = $this->targets->resolve($owner, (string) $data['attach_to'], RecordTargets::ATTACHABLE);
            if ($target === null) {
                throw new FinanceRuleViolation('That record was not found among yours.', 'attach_to');
            }
        }
        $attributes = $this->details($data, $file->getClientOriginalName(), $target === null);
        $hash = hash_file('sha256', $file->getRealPath());
        $duplicate = Attachment::query()->ownedBy($owner)->where('sha256', $hash)->value('reference');
        $path = 'documents/'.$owner->getKey().'/'.Str::lower((string) Str::ulid()).'.'.self::MIME_TYPES[$mime];

        if (Storage::disk(self::DISK)->putFileAs(dirname($path), $file, basename($path)) === false) {
            throw new FinanceRuleViolation('The file could not be saved. Try again.', 'file');
        }
        try {
            $attachment = DB::transaction(function () use ($owner, $file, $attributes, $target, $mime, $hash, $path): Attachment {
                $attachment = Attachment::newForOwner($owner, $attributes + [
                    'attachable_type' => $target ? RecordTargets::typeOf($target) : null,
                    'attachable_id' => $target?->getKey(),
                    'original_filename' => mb_substr($this->safeFilename($file->getClientOriginalName(), self::MIME_TYPES[$mime]), 0, 255),
                    'storage_path' => $path,
                    'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => $hash,
                ]);
                $attachment->reference = $this->references->next($owner, 'ATT');
                $attachment->created_by = $owner->getKey();
                $attachment->save();
                $this->history->record($owner, 'documents.created', 'documents', $target ? 'File attached to '.$target->getAttribute('reference') : 'Document added', $attachment);

                return $attachment;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }

        return [$attachment, $duplicate];
    }

    public function update(User $actor, Attachment $attachment, array $data): Attachment
    {
        return DB::transaction(function () use ($actor, $attachment, $data): Attachment {
            $attachment->fill($this->details($data, $attachment->original_filename, $attachment->attachable_type === null));
            $changed = array_keys($attachment->getDirty());
            $attachment->updated_by = $actor->getKey();
            $attachment->save();
            if ($changed !== []) {
                $this->history->record($actor, 'documents.updated', 'documents', 'Document details updated', $attachment, $changed);
            }

            return $attachment;
        });
    }

    public function delete(User $actor, Attachment $attachment): void
    {
        $this->lifecycle->softDelete($actor, $attachment, 'documents', 'this file', '');
    }

    public function restore(User $actor, Attachment $attachment): void
    {
        $this->lifecycle->restore($actor, $attachment, 'documents', 'this file');
    }

    public function forceDelete(User $actor, Attachment $attachment): void
    {
        $this->lifecycle->forceDelete($actor, $attachment, 'documents', 'this file');
    }

    /** The file itself, for its owner. Images may be shown inline (preview); everything else downloads. */
    public function download(User $actor, Attachment $attachment, bool $inline = false): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        if (! $disk->exists($attachment->storage_path)) {
            abort(404);
        }
        $inline = $inline && str_starts_with($attachment->mime_type, 'image/');
        if (! $inline) {
            // MRD Part 24: downloads reach the user activity dashboard as an event and a safe reference (the file
            // type), never the title or filename.
            app(ActivityLogger::class)->log((string) $attachment->user_id, 'documents.downloaded', 'documents', 'Document downloaded', $actor,
                adminVisible: true, safeReference: 'document.'.(self::MIME_TYPES[$attachment->mime_type] ?? 'file'),
                recordType: 'attachments', recordId: (string) $attachment->getKey(), recordReference: $attachment->reference);
        }
        $headers = [
            'Content-Type' => $attachment->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        return $inline
            ? $disk->response($attachment->storage_path, $attachment->original_filename, $headers, 'inline')
            : $disk->download($attachment->storage_path, $attachment->original_filename, $headers);
    }

    /** @return array<string, mixed> */
    private function details(array $data, string $filename, bool $standalone): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $title = trim(pathinfo($filename, PATHINFO_FILENAME)) ?: 'Document';
        }
        if (mb_strlen($title) > 200) {
            throw new FinanceRuleViolation('Enter a title of up to 200 characters.', 'title');
        }
        $type = filled($data['document_type'] ?? null) ? (string) $data['document_type'] : null;
        if ($type !== null && ! array_key_exists($type, self::DOCUMENT_TYPES)) {
            throw new FinanceRuleViolation('Choose a document type from the list.', 'document_type');
        }
        $date = filled($data['document_date'] ?? null) ? (string) $data['document_date'] : null;
        if ($date !== null && (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1 || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
            throw new FinanceRuleViolation('Enter a valid date.', 'document_date');
        }

        return ['title' => $title, 'document_type' => $type, 'document_date' => $date, 'is_financial_document' => $standalone || (bool) ($data['is_financial_document'] ?? false)];
    }

    /** The name offered when downloading: letters, digits, spaces, dot, dash and underscore, with the real extension. */
    private function safeFilename(string $name, string $extension): string
    {
        $base = trim(preg_replace('/[^\p{L}\p{N} ._-]+/u', '', pathinfo($name, PATHINFO_FILENAME)) ?? '', ' .');

        return ($base === '' ? 'document' : $base).'.'.$extension;
    }
}
