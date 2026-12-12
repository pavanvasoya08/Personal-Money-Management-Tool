<?php

namespace App\Policies;

/** Card records: permission cards.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class CardPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'cards';
    }
}
