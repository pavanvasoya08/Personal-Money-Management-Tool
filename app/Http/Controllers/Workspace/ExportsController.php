<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Models\Export;
use App\Services\Exports\Exporter;
use App\Services\Exports\ReportDocuments;
use App\Services\Finance\FinanceRuleViolation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The signed-in user's own exports (R-8): request one (the report's `<module>.export` key), see its status, and
 * download it while its 24 hours last. Exports are looked up within the user's own rows, so another user's
 * export is simply not found.
 */
class ExportsController extends Controller
{
    public function index(Request $request): View
    {
        $exports = Export::query()->ownedBy($request->user())->where('created_at', '>=', now('UTC')->subDays(7))
            ->orderByDesc('created_at')->paginate(25);

        return view('workspace.exports.index', ['exports' => $exports]);
    }

    public function store(Request $request, Exporter $exporter): RedirectResponse
    {
        $data = $request->validate([
            'report' => ['required', 'string', Rule::in(array_keys(ReportDocuments::TYPES))],
            'format' => ['required', 'string', Rule::in(array_keys(ReportDocuments::FORMATS))],
        ]);
        try {
            $exporter->request($request->user(), $data['report'], $data['format'], $request->except(['_token', 'report', 'format']));
        } catch (FinanceRuleViolation $e) {
            return back()->with('toasts', [['title' => 'Export not started', 'message' => $e->getMessage(), 'tone' => 'danger']]);
        }

        return redirect()->route('workspace.exports.index')->with('toasts', [['title' => 'Export started',
            'message' => 'Your '.ReportDocuments::FORMATS[$data['format']].' file is being prepared. You will get a notification when it is ready.', 'tone' => 'success']]);
    }

    public function download(Request $request, string $id): StreamedResponse|RedirectResponse
    {
        $export = Export::query()->ownedBy($request->user())->whereKey($id)->firstOrFail();
        if (! Exporter::downloadable($request->user(), $export)) {
            abort_unless($request->user()->can($export->module.'.export'), 403);

            return redirect()->route('workspace.exports.index')->with('toasts', [['title' => 'File not available',
                'message' => 'This file is no longer available. Files are kept for 24 hours; export the report again.', 'tone' => 'warning']]);
        }
        $export->forceFill(['downloaded_at' => now('UTC')])->save();
        $name = str_replace('_', '-', $export->report_type).'-'.$export->ready_at->format('Ymd-His').'.'.$export->format;

        return Storage::disk(Exporter::DISK)->download($export->storage_path, $name, ['Cache-Control' => 'no-store, private']);
    }
}
