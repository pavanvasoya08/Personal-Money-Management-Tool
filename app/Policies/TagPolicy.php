<?php

namespace App\Policies;

/** Tags: the categories.* keys ("Categories and tags") and ownership (OwnedRecordPolicy). */
class TagPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'categories';
    }
}
