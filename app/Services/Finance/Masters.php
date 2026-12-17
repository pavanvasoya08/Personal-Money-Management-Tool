<?php

namespace App\Services\Finance;

use App\Models\User;
use App\Services\Obligations\Clock;
use App\Support\UserTime;

/** Small shared helpers for the Phase 6 master-record managers. */
trait Masters
{
    /** Fields whose value changed (names only, for history). @param  array<string, mixed>  $before */
    private function changedFields(array $before, array $after): array
    {
        $changed = [];
        foreach ($after as $field => $value) {
            if ((string) ($before[$field] ?? '') !== (string) ($value ?? '')) {
                $changed[] = $field;
            }
        }

        return $changed;
    }

    private function timezone(User|string $user): string
    {
        $id = $user instanceof User ? (string) $user->getKey() : $user;

        return Clock::timezone((string) $id);
    }

    /** UTC start of the owner's local calendar day. */
    private function dayStartUtc(User|string $user, string $date): string
    {
        return UserTime::localDayStartUtc($date, $this->timezone($user))->format('Y-m-d H:i:s');
    }

    private static function blankToNull(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value);
    }
}
