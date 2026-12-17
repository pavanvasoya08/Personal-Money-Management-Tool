<?php

namespace App\Services\Import;

use App\Services\Finance\FinanceRuleViolation;
use DateTimeImmutable;

/**
 * NEW-002: reads a bank or card statement CSV for the import review. Nothing is saved here: the parsed rows
 * only feed the review page, where the user ticks each row to record (no automatic transaction creation).
 *
 * - The delimiter (comma, semicolon or tab) is taken from the first line; a UTF-8 BOM is ignored.
 * - The first row is the header. At most MAX_ROWS data rows; empty lines are skipped.
 * - Amounts accept ₹, Rs, INR, thousands separators, a leading minus, (brackets) and a trailing Dr / Cr.
 */
final class StatementCsv
{
    public const MAX_ROWS = 1000;

    public const DATE_FORMATS = [
        'd/m/Y' => 'DD/MM/YYYY (31/12/2026)',
        'd-m-Y' => 'DD-MM-YYYY (31-12-2026)',
        'Y-m-d' => 'YYYY-MM-DD (2026-12-31)',
        'm/d/Y' => 'MM/DD/YYYY (12/31/2026)',
        'd M Y' => 'DD Mon YYYY (31 Dec 2026)',
        'd-M-Y' => 'DD-Mon-YYYY (31-Dec-2026)',
        'd/m/y' => 'DD/MM/YY (31/12/26)',
    ];

    /** @return array{header: list<string>, rows: list<list<string>>} */
    public static function read(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new FinanceRuleViolation('The file could not be read.', 'file');
        }
        $first = (string) fgets($handle);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first) ?? $first;
        $counts = [',' => substr_count($first, ','), ';' => substr_count($first, ';'), "\t" => substr_count($first, "\t")];
        arsort($counts);
        $delimiter = (string) array_key_first($counts);
        $header = array_map(fn ($c) => trim((string) $c), str_getcsv(rtrim($first, "\r\n"), $delimiter, '"', ''));
        if (count(array_filter($header, fn ($c) => $c !== '')) < 2) {
            fclose($handle);
            throw new FinanceRuleViolation('The first row should name the columns, for example Date, Description, Amount.', 'file');
        }
        $rows = [];
        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $cells = array_map(fn ($c) => trim((string) $c), $cells);
            if (array_filter($cells, fn ($c) => $c !== '') === []) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                throw new FinanceRuleViolation('The file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.', 'file');
            }
            $rows[] = array_pad(array_slice($cells, 0, count($header)), count($header), '');
        }
        fclose($handle);
        if ($rows === []) {
            throw new FinanceRuleViolation('The file has no rows under its header.', 'file');
        }

        return ['header' => $header, 'rows' => $rows];
    }

    /** "₹1,23,456.70 Dr" → "-123456.70"; "(500)" → "-500.00"; null when it is not an amount. */
    public static function amount(string $text): ?string
    {
        $t = trim(str_ireplace(['₹', 'INR', 'Rs.', 'Rs'], '', $text));
        $negative = false;
        if (preg_match('/\s*(dr|cr)\.?$/i', $t, $m) === 1) {
            $negative = strtolower($m[1]) === 'dr';
            $t = trim(substr($t, 0, -strlen($m[0])));
        }
        if (preg_match('/^\((.*)\)$/', $t, $m) === 1) {
            $negative = true;
            $t = $m[1];
        }
        $t = str_replace([',', ' ', "\u{00A0}"], '', $t);
        if (str_starts_with($t, '-')) {
            $negative = ! $negative;
            $t = substr($t, 1);
        } elseif (str_starts_with($t, '+')) {
            $t = substr($t, 1);
        }
        if (preg_match('/^\d{1,13}(\.\d{1,2})?$/', $t) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $t), 2, '');
        $value = ltrim($whole, '0') === '' ? '0' : ltrim($whole, '0');
        $value .= '.'.str_pad($fraction, 2, '0');

        return $negative && $value !== '0.00' ? '-'.$value : $value;
    }

    /** The calendar date (Y-m-d) of a cell in the chosen format; a time part after the date is ignored. */
    public static function date(string $text, string $format): ?string
    {
        if (! array_key_exists($format, self::DATE_FORMATS)) {
            return null;
        }
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $candidate = in_array($format, ['d M Y'], true) ? implode(' ', array_slice($parts, 0, 3)) : ($parts[0] ?? '');
        $date = DateTimeImmutable::createFromFormat('!'.$format, $candidate);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }
        $year = (int) $date->format('Y');

        return $year >= 1990 && $year <= 2100 ? $date->format('Y-m-d') : null;
    }
}
