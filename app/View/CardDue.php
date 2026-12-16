<?php

namespace App\View;

use DateTimeImmutable;

/**
 * UX-011: the next payment due date of a credit card from its payment due day (1–31), on or after today in
 * the user's timezone; a day past the month's end falls on its last day (as in the Financial calendar). Display
 * only: no amount is worked out (a statement amount is not part of the approved rules).
 */
final class CardDue
{
    /** @return array{date: string, days: int}|null */
    public static function next(?int $dueDay, string $today): ?array
    {
        if ($dueDay === null || $dueDay < 1 || $dueDay > 31) {
            return null;
        }
        $base = new DateTimeImmutable($today);
        foreach ([0, 1] as $add) {
            $month = $base->modify('first day of this month')->modify('+'.$add.' month');
            $date = $month->setDate((int) $month->format('Y'), (int) $month->format('m'), min($dueDay, (int) $month->format('t')));
            if ($date->format('Y-m-d') >= $base->format('Y-m-d')) {
                return ['date' => $date->format('Y-m-d'), 'days' => (int) $base->diff($date)->days];
            }
        }

        return null;
    }
}
