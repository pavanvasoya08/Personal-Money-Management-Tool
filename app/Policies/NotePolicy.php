<?php

namespace App\Policies;

/** Personal finance notes: the notes.* keys and ownership (OwnedRecordPolicy). */
class NotePolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'notes';
    }
}
