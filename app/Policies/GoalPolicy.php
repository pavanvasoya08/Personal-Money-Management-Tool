<?php

namespace App\Policies;

/** Goals: permission goals.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class GoalPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'goals';
    }
}
