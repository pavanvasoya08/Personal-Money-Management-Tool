<?php

namespace App\Policies;

/** Note categories: the notes.* keys and ownership (OwnedRecordPolicy). */
class NoteCategoryPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'notes';
    }
}
