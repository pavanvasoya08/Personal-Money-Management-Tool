<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * History records (class D) are append-only in the application. The database triggers reject UPDATE and
 * DELETE as well; redaction runs only through the pmm_redact_* procedures and deletion only through the
 * retention and user-deletion jobs (later phases).
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException(static::class.' is append-only history.'));
        static::deleting(fn () => throw new LogicException(static::class.' is append-only history.'));
    }
}
