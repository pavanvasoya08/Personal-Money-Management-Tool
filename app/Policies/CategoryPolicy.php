<?php

namespace App\Policies;

/** Category records: permission categories.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class CategoryPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'categories';
    }
}
