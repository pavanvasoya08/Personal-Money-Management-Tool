<?php

namespace App\Policies;

/** Reconciliations: permission reconciliation.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class ReconciliationPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'reconciliation';
    }
}
