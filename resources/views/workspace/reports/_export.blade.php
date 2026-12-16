{{--
    "Export" control: requests a background export (R-8) of $report with the page's parameters ($params).
    Shown only with $module.export; the Exporter checks the key again.
--}}
@can($module.'.export')
    <form method="POST" action="{{ route('workspace.exports.store') }}" class="d-flex gap-2 align-items-center pmm-export-form">
        @csrf
        <input type="hidden" name="report" value="{{ $report }}">
        @foreach ($params as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <label class="visually-hidden" for="export-format-{{ $report }}">File format</label>
        <select id="export-format-{{ $report }}" name="format" class="form-select form-select-sm w-auto">
            @foreach (\App\Services\Exports\ReportDocuments::FORMATS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
        </select>
        <x-button type="submit" variant="default" size="sm" icon="icon-download">Export</x-button>
    </form>
@endcan
