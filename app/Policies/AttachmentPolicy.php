<?php

namespace App\Policies;

/** Attachments and financial documents: the documents.* keys and ownership (OwnedRecordPolicy). */
class AttachmentPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'documents';
    }
}
