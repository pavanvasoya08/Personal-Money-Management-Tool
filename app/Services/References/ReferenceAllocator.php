<?php

namespace App\Services\References;

use App\Models\User;
use App\Support\DisplayReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Allocates per-user display references (TXN-000001 …) through the database procedure
 * pmm_next_reference, which locks the owner's counter row (SELECT … FOR UPDATE) until the surrounding
 * transaction commits. Call it inside the same DB::transaction() that inserts the record: then concurrent
 * requests can never receive the same number, and a rolled-back insert consumes none. Numbers never go
 * down and are never reused, also after deletion; there is no reset by month or financial year (U-9).
 *
 * USR-, ACT- and AUD- references are global and are set by database triggers, not here.
 */
class ReferenceAllocator
{
    public function next(User|string $owner, string $prefix): string
    {
        if (! in_array($prefix, DisplayReference::PER_USER, true)) {
            throw new InvalidArgumentException("{$prefix} is not a per-user reference prefix.");
        }

        if (DB::transactionLevel() === 0) {
            throw new LogicException('Allocate a reference inside the database transaction that inserts the record.');
        }

        $ownerId = $owner instanceof User ? (string) $owner->getKey() : $owner;

        DB::statement('CALL pmm_next_reference(?, ?, ?, @pmm_reference)', [$ownerId, $prefix, (string) Str::ulid()]);

        return (string) DB::selectOne('SELECT @pmm_reference AS reference')->reference;
    }
}
