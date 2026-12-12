<?php

namespace App\Policies;

/** Transaction records: permission transactions.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class TransactionPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'transactions';
    }
}
