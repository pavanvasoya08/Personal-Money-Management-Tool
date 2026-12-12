<?php

namespace App\Services\Security;

use Carbon\CarbonImmutable;
use RuntimeException;

/** The resend limit (1 initial + 3 resends in a rolling window, N-9) has been reached. */
final class OtpThrottled extends RuntimeException
{
    public function __construct(public readonly CarbonImmutable $availableAt)
    {
        parent::__construct('One-time code limit reached.');
    }
}
