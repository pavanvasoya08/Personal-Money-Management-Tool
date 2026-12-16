<?php

namespace App\Policies;

/** Subscriptions: permission subscriptions.* plus ownership (OwnedRecordPolicy). No administrative bypass. */
class SubscriptionPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'subscriptions';
    }
}
