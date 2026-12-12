<?php

namespace App\Support;

/**
 * Cleans an amount typed in a form ("₹1,23,456.50", " 2500 ") into a plain decimal string for validation.
 * Never converts to float: amounts stay strings until MariaDB stores them as DECIMAL(15,2).
 */
final class MoneyInput
{
    /** Positive amounts: up to 13 digits before the point and at most 2 after (DECIMAL(15,2)). */
    public const POSITIVE = '/^(?!0+(\.0{1,2})?$)\d{1,13}(\.\d{1,2})?$/';

    /** Signed amounts (an opening balance may be negative for an overdrawn account). */
    public const SIGNED = '/^-?\d{1,13}(\.\d{1,2})?$/';

    public static function clean(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $clean = str_replace(['₹', ',', ' ', "\u{00A0}"], '', trim((string) $value));
        $clean = str_replace("\u{2212}", '-', $clean);

        return $clean === '' ? null : $clean;
    }
}
