{{--
    PDF export (DomPDF, D-18). Rendered only from an ExportDocument the application built; every value is
    escaped. No remote resources, images or scripts. $format(type, value) formats a cell for print.
--}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $document->title }}</title>
<style>
    @page { margin: 18mm 14mm 16mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9pt; color: #111827; }
    h1 { font-size: 15pt; margin: 0 0 2pt; }
    .sub { color: #4b5563; margin: 0 0 12pt; }
    h2 { font-size: 11pt; margin: 14pt 0 5pt; padding-bottom: 3pt; border-bottom: 1pt solid #d1d5db; }
    table { width: 100%; border-collapse: collapse; page-break-inside: auto; }
    tr { page-break-inside: avoid; }
    th { text-align: left; font-weight: bold; background: #f3f4f6; padding: 4pt 5pt; border-bottom: 1pt solid #d1d5db; }
    td { padding: 3pt 5pt; border-bottom: 0.5pt solid #e5e7eb; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .note { color: #4b5563; font-size: 8pt; margin-top: 4pt; }
    .empty { color: #6b7280; font-style: italic; }
    footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #6b7280; }
</style>
</head>
<body>
    <footer>Personal Money Management · {{ $document->title }} · {{ $document->subtitle }} · Private: for the account holder only</footer>
    <h1>{{ $document->title }}</h1>
    <p class="sub">{{ $document->subtitle }}</p>
    @foreach ($document->sections as $section)
        <h2>{{ $section['title'] }}</h2>
        @if ($section['rows'] === [])
            <p class="empty">Nothing in this period.</p>
        @else
            <table>
                <thead><tr>@foreach ($section['columns'] as [$label, $type])<th @class(['num' => $type !== 'text'])>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($section['rows'] as $row)
                        <tr>@foreach ($section['columns'] as $i => [$label, $type])<td @class(['num' => $type !== 'text'])>{{ $format($type, $row[$i] ?? '') }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($section['note'])<p class="note">{{ $section['note'] }}</p>@endif
    @endforeach
</body>
</html>
