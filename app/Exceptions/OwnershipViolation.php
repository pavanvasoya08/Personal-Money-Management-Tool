<?php

namespace App\Exceptions;

use LogicException;

/** A programming error that would break financial ownership. Never shown to users with details. */
class OwnershipViolation extends LogicException
{
    public static function missingOwner(string $model): self
    {
        return new self("{$model} cannot be saved without an owner (user_id).");
    }

    public static function ownerChange(string $model): self
    {
        return new self("The owner of a {$model} record cannot be changed.");
    }

    public static function notOwnerScoped(string $model): self
    {
        return new self("{$model} is not an owner-scoped model.");
    }
}
