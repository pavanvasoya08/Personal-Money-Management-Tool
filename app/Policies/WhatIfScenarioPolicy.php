<?php

namespace App\Policies;

/** What If scenarios: the simulator.* keys and ownership (OwnedRecordPolicy). */
class WhatIfScenarioPolicy extends OwnedRecordPolicy
{
    protected function module(): string
    {
        return 'simulator';
    }
}
