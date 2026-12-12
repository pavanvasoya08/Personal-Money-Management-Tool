<?php

namespace App\Services\Finance;

use RuntimeException;

/**
 * Raised before anything is saved when a new transaction looks like one already recorded. It is a warning,
 * never a block: the form shows the matches and the user can save anyway (Financial Calculation Rules,
 * Duplicate transaction warning).
 */
final class PossibleDuplicate extends RuntimeException
{
    /** @param  list<array{reference: string, occurred_at: string, amount: string, description: ?string}>  $matches */
    public function __construct(public readonly array $matches)
    {
        parent::__construct('This looks like a transaction you already recorded.');
    }
}
