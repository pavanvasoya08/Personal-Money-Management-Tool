<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Workspace\Concerns\HandlesFinanceRecords;
use App\Models\Attachment;
use App\Services\Documents\DocumentManager;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Records\RecordTargets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Financial Documents and attachments (ATT; MRD Parts 14 and 22), permission documents.*. The library lists
 * standalone documents and attachments marked "show in Financial Documents"; "All files" also lists the other
 * attachments. Files are downloaded only through download(), for their owner.
 */
class DocumentsController extends Controller
{
    use HandlesFinanceRecords;

    public function index(Request $request, RecordTargets $targets): View
    {
        $user = $request->user();
        $bin = $this->inBin($request);
        $all = $request->query('show') === 'all';
        $q = trim((string) $request->query('q'));
        $files = ($bin ? Attachment::onlyTrashed() : Attachment::query())->ownedBy($user)
            ->when(! $all && ! $bin, fn ($query) => $query->where('is_financial_document', true))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('title', 'like', $this->like($q))->orWhere('original_filename', 'like', $this->like($q))->orWhere('reference', 'like', $this->like($q))))
            ->when(array_key_exists((string) $request->query('type'), DocumentManager::DOCUMENT_TYPES), fn ($query) => $query->where('document_type', $request->query('type')))
            ->orderByDesc('created_at')->orderBy('id')
            ->paginate($this->perPage($request))->withQueryString();

        return view('workspace.documents.index', [
            'files' => $files, 'bin' => $bin, 'all' => $all,
            'targets' => $targets->describe($user, $files->getCollection()->filter(fn ($f) => $f->attachable_type !== null)->map(fn ($f) => [$f->attachable_type, $f->attachable_id])),
        ]);
    }

    public function create(Request $request, RecordTargets $targets): View
    {
        $attachTo = (string) $request->query('attach_to');
        $target = $targets->resolve($request->user(), $attachTo, RecordTargets::ATTACHABLE);

        return view('workspace.documents.form', ['file' => null, 'attachTo' => $target ? $attachTo : null, 'target' => $target, 'maxKb' => DocumentManager::maxKilobytes()]);
    }

    public function store(Request $request, DocumentManager $documents): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.DocumentManager::maxKilobytes()],
            'title' => ['nullable', 'string', 'max:200'],
            'document_type' => ['nullable', 'string', 'max:30'],
            'document_date' => ['nullable', 'date_format:Y-m-d'],
            'attach_to' => ['nullable', 'string', 'max:40'],
        ], ['file.max' => 'The file is larger than '.DocumentManager::maxKilobytes().' KB.']);

        try {
            [$file, $duplicate] = $documents->store($request->user(), $request->file('file'), $data + ['is_financial_document' => $request->boolean('is_financial_document')]);
        } catch (FinanceRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }
        $message = $duplicate ? 'You already keep an identical file as '.$duplicate.'.' : '';
        if ($request->input('return') === 'record' && $file->attachable_type !== null) {
            return back()->with('toasts', [['title' => 'File attached', 'message' => $message ?: $file->reference.' is attached.', 'tone' => $duplicate ? 'info' : 'success']]);
        }

        return $this->done('workspace.documents.show', $file->reference, $file->attachable_type ? 'File attached' : 'Document added', $message, $duplicate ? 'info' : 'success');
    }

    public function show(Request $request, RecordTargets $targets, string $reference): View
    {
        $file = $this->owned($request, Attachment::class, $reference);

        return view('workspace.documents.show', [
            'file' => $file,
            'target' => $file->attachable_type ? ($targets->describe($request->user(), [[$file->attachable_type, $file->attachable_id]])[$file->attachable_type.':'.$file->attachable_id] ?? null) : null,
        ]);
    }

    public function edit(Request $request, string $reference): View
    {
        return view('workspace.documents.form', ['file' => $this->owned($request, Attachment::class, $reference, 'update'), 'attachTo' => null, 'target' => null, 'maxKb' => DocumentManager::maxKilobytes()]);
    }

    public function update(Request $request, DocumentManager $documents, string $reference): RedirectResponse
    {
        $file = $this->owned($request, Attachment::class, $reference, 'update');
        $data = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'document_type' => ['nullable', 'string', 'max:30'],
            'document_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return $this->attempt(fn () => $documents->update($request->user(), $file, $data + ['is_financial_document' => $request->boolean('is_financial_document')]),
            fn () => $this->done('workspace.documents.show', $file->reference, 'Details saved'));
    }

    public function download(Request $request, DocumentManager $documents, string $reference): StreamedResponse
    {
        $file = $this->owned($request, Attachment::class, $reference);

        return $documents->download($request->user(), $file);
    }

    public function preview(Request $request, DocumentManager $documents, string $reference): StreamedResponse
    {
        $file = $this->owned($request, Attachment::class, $reference);
        abort_unless(str_starts_with($file->mime_type, 'image/'), 404);

        return $documents->download($request->user(), $file, inline: true);
    }

    public function destroy(Request $request, DocumentManager $documents, string $reference): RedirectResponse
    {
        $file = $this->owned($request, Attachment::class, $reference, 'delete');

        return $this->attempt(fn () => $documents->delete($request->user(), $file),
            fn () => $request->input('return') === 'record'
                ? back()->with('toasts', [['title' => 'Moved to the Recycle Bin', 'message' => 'You can restore '.$file->reference.' from Documents.', 'tone' => 'success']])
                : $this->done('workspace.documents.index', [], 'Moved to the Recycle Bin', 'You can restore '.$file->reference.' from the Recycle Bin.'));
    }

    public function restore(Request $request, DocumentManager $documents, string $reference): RedirectResponse
    {
        $file = $this->owned($request, Attachment::class, $reference, 'restore', trashed: true);

        return $this->attempt(fn () => $documents->restore($request->user(), $file),
            fn () => $this->done('workspace.documents.index', ['view' => 'deleted'], 'File restored'));
    }

    public function forceDelete(Request $request, DocumentManager $documents, string $reference): RedirectResponse
    {
        $file = $this->owned($request, Attachment::class, $reference, 'forceDelete', trashed: true);

        return $this->attempt(fn () => $documents->forceDelete($request->user(), $file),
            fn () => $this->done('workspace.documents.index', ['view' => 'deleted'], 'Deleted permanently', 'The file was removed from storage.'));
    }
}
