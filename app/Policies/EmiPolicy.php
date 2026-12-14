<?php

namespace App\Policies;

/** EMI plans: permission emi.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class EmiPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'emi';
    }
}
