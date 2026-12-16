<?php

namespace App\Services\Exports;

use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use RuntimeException;

/**
 * Writes an ExportDocument as CSV, Excel (OpenSpout) or PDF (DomPDF), D-18.
 *
 * - CSV: UTF-8 with a byte-order mark so Excel reads ₹ and names correctly; amounts as plain decimals.
 * - Excel: one sheet per section; amounts are numbers with an INR format.
 * - PDF: the application's own Blade view (resources/views/exports/document.blade.php), rendered with remote
 *   resources, PHP and JavaScript off and file access limited to that folder (config/dompdf.php).
 * - Text that a spreadsheet would run as a formula (starting with =, +, -, @, tab or carriage return) is written
 *   with a leading apostrophe in CSV, and never as a formula in Excel.
 */
final class ExportWriter
{
    public function write(ExportDocument $document, string $format, string $path): void
    {
        match ($format) {
            'csv' => $this->csv($document, $path),
            'xlsx' => $this->xlsx($document, $path),
            'pdf' => $this->pdf($document, $path),
            default => throw new InvalidArgumentException('Unknown export format.'),
        };
    }

    /** A text cell made safe for spreadsheets (formula injection). Numbers in money/percent/count columns are left alone. */
    public static function safeText(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$text : $text;
    }

    private function csv(ExportDocument $document, string $path): void
    {
        $out = fopen($path, 'wb');
        if ($out === false) {
            throw new RuntimeException('The export file could not be created.');
        }
        fwrite($out, "\u{FEFF}");
        fputcsv($out, [self::safeText($document->title)], escape: '');
        fputcsv($out, [self::safeText($document->subtitle)], escape: '');
        foreach ($document->sections as $section) {
            fputcsv($out, [], escape: '');
            fputcsv($out, [self::safeText($section['title'])], escape: '');
            fputcsv($out, array_map(fn ($c) => self::safeText($c[0]), $section['columns']), escape: '');
            foreach ($section['rows'] as $row) {
                fputcsv($out, $this->cells($section['columns'], $row, fn ($v) => (string) $v), escape: '');
            }
            if ($section['note']) {
                fputcsv($out, [self::safeText($section['note'])], escape: '');
            }
        }
        fclose($out);
    }

    private function xlsx(ExportDocument $document, string $path): void
    {
        $writer = new XlsxWriter;
        $writer->openToFile($path);
        $bold = new Style(fontBold: true);
        $title = new Style(fontBold: true, fontSize: 14);
        $money = new Style(format: '"₹"#,##0.00;-"₹"#,##0.00');
        $first = true;
        foreach ($document->sections as $section) {
            $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $first = false;
            $sheet->setName(self::sheetName($section['title'], $sheet->getIndex()));
            $writer->addRow(Row::fromValuesWithStyle([$document->title.' — '.$section['title']], $title, detectFormulas: false));
            $writer->addRow(Row::fromValues([$document->subtitle], detectFormulas: false));
            $writer->addRow(Row::fromValues([], detectFormulas: false));
            $writer->addRow(Row::fromValuesWithStyle(array_map(fn ($c) => $c[0], $section['columns']), $bold, detectFormulas: false));
            $styles = [];
            foreach ($section['columns'] as $i => [, $type]) {
                if ($type === 'money') {
                    $styles[$i] = $money;
                }
            }
            foreach ($section['rows'] as $row) {
                $writer->addRow(Row::fromValuesWithStyles($this->cells($section['columns'], $row, fn ($v) => $v, numbers: true), $styles, detectFormulas: false));
            }
            if ($section['note']) {
                $writer->addRow(Row::fromValues([], detectFormulas: false));
                $writer->addRow(Row::fromValues([$section['note']], detectFormulas: false));
            }
        }
        $writer->close();
    }

    private function pdf(ExportDocument $document, string $path): void
    {
        $pdf = Pdf::loadView('exports.document', ['document' => $document, 'format' => fn (string $type, mixed $v) => match ($type) {
            'money' => is_numeric($v) ? Money::format((string) $v) : (string) $v,
            'percent' => is_numeric($v) ? $v.'%' : (string) $v,
            default => (string) $v,
        }])->setPaper('a4', $this->wide($document) ? 'landscape' : 'portrait');
        if (file_put_contents($path, $pdf->output()) === false) {
            throw new RuntimeException('The export file could not be written.');
        }
    }

    /**
     * @param  list<array{0: string, 1: string}>  $columns
     * @param  list<mixed>  $row
     * @return list<mixed>
     */
    private function cells(array $columns, array $row, callable $plain, bool $numbers = false): array
    {
        $out = [];
        foreach ($columns as $i => [, $type]) {
            $value = $row[$i] ?? '';
            $out[] = match (true) {
                $numbers && $type === 'count' && is_numeric($value) => (int) $value,
                $numbers && in_array($type, ['money', 'percent'], true) && is_numeric($value) => (float) $value,
                in_array($type, ['money', 'percent', 'count'], true) && is_numeric($value) => $plain((string) $value),
                default => $numbers ? (string) $value : self::safeText($value),
            };
        }

        return $out;
    }

    private function wide(ExportDocument $document): bool
    {
        foreach ($document->sections as $section) {
            if (count($section['columns']) > 6) {
                return true;
            }
        }

        return false;
    }

    /** Excel sheet names: at most 31 characters, none of : \ / ? * [ ], unique by position. */
    private static function sheetName(string $title, int $index): string
    {
        $name = trim(str_replace([':', '\\', '/', '?', '*', '[', ']'], ' ', $title));

        return mb_substr(($index + 1).' '.$name, 0, 31);
    }
}
