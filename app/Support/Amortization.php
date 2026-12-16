<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * EMI arithmetic (Financial Calculation Rules, EMI). Reducing balance, as Indian lenders use:
 *
 *   EMI = P × r × (1 + r)^n ÷ ((1 + r)^n − 1), r = annual rate ÷ 12 ÷ 100; with a 0% rate, EMI = P ÷ n.
 *   Installment k: interest = O(k−1) × r, principal = EMI − interest; the last installment's principal is
 *   whatever is left, so the plan closes at exactly ₹0.00.
 *
 * Intermediate values use exact decimals to 10 places, then round half up to the paisa. Amounts in and out are
 * decimal strings with two places. No floating point is used anywhere.
 */
final class Amortization
{
    private const SCALE = 10;

    /** The installment for a principal, an annual rate (percent) and a number of months. */
    public static function emi(string $principal, string $annualRate, int $months): string
    {
        if ($months < 1) {
            throw new InvalidArgumentException('The tenure must be at least one month.');
        }
        $p = BigDecimal::of($principal);
        $r = self::monthlyRate($annualRate);
        if ($r->isZero()) {
            return (string) $p->dividedBy($months, 2, RoundingMode::HalfUp);
        }
        $growth = BigDecimal::one()->plus($r)->power($months);
        $emi = $p->multipliedBy($r)->multipliedBy($growth)->dividedBy($growth->minus(1), self::SCALE, RoundingMode::HalfUp);

        return (string) $emi->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * The schedule from an outstanding principal: each row has principal, interest and amount. Stops when the
     * principal is repaid, so an EMI larger than needed gives fewer rows. $maxRows guards against an EMI that
     * never repays the principal.
     *
     * @return list<array{principal: string, interest: string, amount: string}>
     */
    public static function schedule(string $outstanding, string $annualRate, string $emi, int $maxRows = 600, ?int $exactRows = null): array
    {
        $o = BigDecimal::of($outstanding);
        $r = self::monthlyRate($annualRate);
        $e = BigDecimal::of($emi);
        $rows = [];
        while ($o->isGreaterThan(0)) {
            if (count($rows) >= $maxRows) {
                throw new InvalidArgumentException('This EMI never repays the loan within '.$maxRows.' months. Enter a larger EMI.');
            }
            $interest = $o->multipliedBy($r)->toScale(2, RoundingMode::HalfUp);
            $principal = $e->minus($interest);
            $last = $exactRows !== null ? count($rows) + 1 === $exactRows : $principal->isGreaterThanOrEqualTo($o);
            if ($last || $principal->isGreaterThan($o)) {
                $principal = $o;
            }
            if (! $principal->isGreaterThan(0)) {
                throw new InvalidArgumentException('This EMI does not even cover the monthly interest. Enter a larger EMI.');
            }
            $rows[] = ['principal' => (string) $principal->toScale(2), 'interest' => (string) $interest, 'amount' => (string) $principal->plus($interest)->toScale(2)];
            $o = $o->minus($principal);
        }

        return $rows;
    }

    /** The EMI and the schedule for a fixed number of months (the last row takes what is left). */
    public static function forTenure(string $outstanding, string $annualRate, int $months, ?string $emi = null): array
    {
        $emi ??= self::emi($outstanding, $annualRate, $months);

        return ['emi' => $emi, 'rows' => self::schedule($outstanding, $annualRate, $emi, $months, $months)];
    }

    /** Simple interest: principal × annual rate ÷ 100 × days ÷ 365, to the paisa. */
    public static function simpleInterest(string $principal, string $annualRate, int $days): string
    {
        if ($days <= 0) {
            return '0.00';
        }

        return (string) BigDecimal::of($principal)->multipliedBy($annualRate)->multipliedBy($days)
            ->dividedBy(36500, self::SCALE, RoundingMode::HalfUp)->toScale(2, RoundingMode::HalfUp);
    }

    private static function monthlyRate(string $annualRate): BigDecimal
    {
        $rate = BigDecimal::of($annualRate);
        if ($rate->isNegative()) {
            throw new InvalidArgumentException('The interest rate cannot be negative.');
        }

        return $rate->dividedBy(1200, self::SCALE, RoundingMode::HalfUp);
    }
}
