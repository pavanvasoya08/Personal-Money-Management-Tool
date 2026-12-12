<?php

namespace App\Services\Security;

/** Outcome of checking an email one-time code. Never carries the code itself. */
enum OtpResult: string
{
    case Accepted = 'accepted';
    case Wrong = 'wrong';
    case Exhausted = 'exhausted';   // the fifth wrong entry invalidated the code (N-5); the account is not locked
    case Expired = 'expired';
    case Missing = 'missing';       // no usable code: consumed, superseded, invalidated or never issued
}
