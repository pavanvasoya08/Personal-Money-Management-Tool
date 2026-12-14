<?php

namespace App\Policies;

/** Budgets: permission budgets.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class BudgetPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'budgets';
    }
}
