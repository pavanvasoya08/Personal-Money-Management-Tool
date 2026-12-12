<?php

namespace App\Policies;

/** Account records: permission accounts.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class AccountPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'accounts';
    }
}
