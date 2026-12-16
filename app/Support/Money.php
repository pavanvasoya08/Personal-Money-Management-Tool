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

    /** The amount with its sign reversed ("-250.00" <-> "250.00"); "0.00" stays "0.00". */
    public static function negate(string|int $amount): string
    {
        $normal = self::normalize($amount);
        if ($normal === '0.00') {
            return $normal;
        }

        return str_starts_with($normal, '-') ? substr($normal, 1) : '-'.$normal;
    }

    /**
     * Whole-number percentage of $part in $whole for display (for example credit used against the limit),
     * worked out in integer paise, so no floating point is involved. 0 when $whole is not positive.
     */
    public static function percentOf(string|int $part, string|int $whole): int
    {
        $wholePaise = self::paise($whole);
        if ($wholePaise <= 0) {
            return 0;
        }

        return intdiv(max(0, self::paise($part)) * 100, $wholePaise);
    }

    /**
     * Percentage of $part in $whole to one decimal place, rounded half up (Financial Calculation Rules:
     * percentages are shown to 1 decimal place), in integer paise. "0.0" when $whole is not positive or $part
     * is negative.
     */
    public static function percentOfDecimal(string|int $part, string|int $whole): string
    {
        $wholePaise = self::paise($whole);
        $partPaise = self::paise($part);
        if ($wholePaise <= 0 || $partPaise <= 0) {
            return '0.0';
        }
        $tenths = intdiv($partPaise * 2000 + $wholePaise, $wholePaise * 2);

        return intdiv($tenths, 10).'.'.($tenths % 10);
    }

    /**
     * Percentage change for comparisons (Financial Calculation Rules, "Month-to-month comparison"): change ÷
     * |comparison| × 100, one decimal, half up, signed like the change ("-12.5", "4.0"). Null when the comparison
     * amount is zero: the figure is then shown as "new".
     */
    public static function percentChange(string|int $change, string|int $comparison): ?string
    {
        $base = abs(self::paise($comparison));
        if ($base === 0) {
            return null;
        }
        $delta = self::paise($change);
        $tenths = self::mulDivRound(abs($delta), 1000, $base);

        return ($delta < 0 && $tenths > 0 ? '-' : '').intdiv($tenths, 10).'.'.($tenths % 10);
    }

    /** $a − $b exactly (integer paise), for display figures such as available credit = limit − outstanding. */
    public static function subtract(string|int $a, string|int $b): string
    {
        return self::fromPaise(self::paise($a) - self::paise($b));
    }

    /** $a + $b exactly (integer paise). */
    public static function add(string|int $a, string|int $b): string
    {
        return self::fromPaise(self::paise($a) + self::paise($b));
    }

    /** -1, 0 or 1, comparing two amounts exactly. */
    public static function compare(string|int $a, string|int $b): int
    {
        return self::paise($a) <=> self::paise($b);
    }

    /**
     * Share $total across $weights in proportion (Financial Calculation Rules, refunds of split expenses):
     * each share is rounded to the paisa (half up) and any rounding difference goes to the largest share, or to
     * the first of equal largest shares. The shares always add up exactly to $total. Keys are preserved.
     *
     * @param  array<array-key, string>  $weights  positive amounts
     * @return array<array-key, string>
     */
    public static function allocate(string|int $total, array $weights): array
    {
        $totalPaise = self::paise($total);
        $weightPaise = array_map(fn ($w) => self::paise($w), $weights);
        $sum = array_sum($weightPaise);
        if ($weights === [] || $sum <= 0) {
            throw new InvalidArgumentException('Allocation needs positive weights.');
        }

        $shares = [];
        foreach ($weightPaise as $key => $weight) {
            $shares[$key] = self::mulDivRound($totalPaise, $weight, $sum);
        }
        $largest = array_search(max($weightPaise), $weightPaise, true);
        $shares[$largest] += $totalPaise - array_sum($shares);

        return array_map(fn (int $paise) => self::fromPaise($paise), $shares);
    }

    /**
     * round_half_up($a × $b ÷ $c) for non-negative integers without overflow: the product is built as a decimal
     * digit string and divided digit by digit (each step stays far below PHP_INT_MAX for DECIMAL(15,2) amounts).
     */
    private static function mulDivRound(int $a, int $b, int $c): int
    {
        $x = array_reverse(str_split((string) $a));
        $y = array_reverse(str_split((string) $b));
        $digits = array_fill(0, count($x) + count($y), 0);
        foreach ($x as $i => $dx) {
            foreach ($y as $j => $dy) {
                $digits[$i + $j] += (int) $dx * (int) $dy;
            }
        }
        for ($k = 0; $k < count($digits) - 1; $k++) {
            $digits[$k + 1] += intdiv($digits[$k], 10);
            $digits[$k] %= 10;
        }

        $quotient = '';
        $remainder = 0;
        foreach (array_reverse($digits) as $digit) {
            $remainder = $remainder * 10 + $digit;
            $quotient .= (string) intdiv($remainder, $c);
            $remainder %= $c;
        }
        $q = (int) (ltrim($quotient, '0') ?: '0');

        return $remainder * 2 >= $c ? $q + 1 : $q;
    }

    public static function fromPaise(int $paise): string
    {
        $negative = $paise < 0;
        $abs = abs($paise);

        return self::normalize(($negative ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT));
    }

    /** Integer paise (DECIMAL(15,2) fits easily in a 64-bit integer). */
    public static function paise(string|int $amount): int
    {
        $normal = self::normalize($amount);
        $negative = str_starts_with($normal, '-');
        [$whole, $fraction] = explode('.', ltrim($normal, '-'));
        $value = (int) $whole * 100 + (int) $fraction;

        return $negative ? -$value : $value;
    }
}
