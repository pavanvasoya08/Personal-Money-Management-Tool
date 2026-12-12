<?php

namespace App\Services\Finance;

use DomainException;

/**
 * A financial rule stopped the change (a record still in use, a closed account, a date before the opening
 * date…). The message is written for the user and never contains amounts or another user's data; $field
 * names the form field it belongs to, so controllers can show it next to that field.
 */
final class FinanceRuleViolation extends DomainException
{
    public function __construct(string $message, public readonly string $field = 'record')
    {
        parent::__construct($message);
    }
}
