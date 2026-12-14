<?php

namespace App\Policies;

/** Money lent and borrowed: permission loans.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class LoanPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'loans';
    }
}
