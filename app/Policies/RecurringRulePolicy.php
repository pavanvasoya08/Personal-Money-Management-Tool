<?php

namespace App\Policies;

/** Recurring transactions: permission recurring.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class RecurringRulePolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'recurring';
    }
}
