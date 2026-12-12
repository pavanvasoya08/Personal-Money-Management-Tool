<?php

namespace App\Policies;

/** BankInstitution records: permission accounts.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class BankInstitutionPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'accounts';
    }
}
