<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * INR presentation. All amounts are Indian Rupees with exactly two decimals (Schema Document, Money).
 * Works on decimal strings (Eloquent 'decimal:2' casts) or whole rupees as integers — never floats, so no
 * binary rounding can creep in. This class formats; it performs no financial calculation or rounding.
 */
final class Money
{
    public const SYMBOL = '₹';

    /** Normalise to a canonical decimal string with two places, e.g. "1234.5" -> "1234.50". */
    public static function normalize(string|int $amount): string
    {
        $value = is_int($amount) ? (string) $amount : trim($amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException('An INR amount must be a decimal with at most 2 places.');
        }

        $whole = ltrim($m[2], '0') ?: '0';
        $paise = str_pad($m[3] ?? '', 2, '0');
        $negative = $m[1] === '-' && ($whole !== '0' || $paise !== '00');

        return ($negative ? '-' : '').$whole.'.'.$paise;
    }

    /** Indian digit grouping: 1,12,50,000.00 (last three digits, then pairs). */
    public static function group(string|int $amount): string
    {
        $normal = self::normalize($amount);
        $negative = str_starts_with($normal, '-');
        [$whole, $paise] = explode('.', ltrim($normal, '-'));

        if (strlen($whole) > 3) {
            $rest = preg_replace('/\B(?=(\d{2})+$)/', ',', substr($whole, 0, -3));
            $whole = $rest.','.substr($whole, -3);
        }

        return ($negative ? '-' : '').$whole.'.'.$paise;
    }

    /**
     * ₹1,12,500.00 — negative amounts use a true minus sign (−₹500.00). Use $signed for "+" on positives
     * where a direction must be shown (never rely on colour alone).
     */
    public static function format(string|int $amount, bool $signed = false): string
    {
        $grouped = self::group($amount);
        $negative = str_starts_with($grouped, '-');
        $digits = ltrim($grouped, '-');
        $sign = $negative ? "\u{2212}" : ($signed && $digits !== '0.00' ? '+' : '');

        return $sign.self::SYMBOL.$digits;
    }

    public static function isNegative(string|int $amount): bool
    {
        return str_starts_with(self::normalize($amount), '-');
    }
}
