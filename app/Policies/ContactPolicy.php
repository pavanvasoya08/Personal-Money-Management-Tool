<?php

namespace App\Policies;

/** Contact records: permission contacts.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class ContactPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'contacts';
    }
}
