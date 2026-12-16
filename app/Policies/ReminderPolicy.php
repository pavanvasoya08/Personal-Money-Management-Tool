<?php

namespace App\Policies;

/** Reminders: the reminders.* keys and ownership (OwnedRecordPolicy). */
class ReminderPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'reminders';
    }
}
