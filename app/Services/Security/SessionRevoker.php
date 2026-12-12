<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ends sessions (database session driver) and invalidates "Keep me signed in" cookies by rotating the
 * remember token. Used for self-service sign-out of other devices, administrative revocation, deactivation,
 * password changes and resets, and two-factor resets.
 */
final class SessionRevoker
{
    /** End every session of the user except $keepSessionId (the current one, when the user acts on themself). */
    public function revoke(User $user, ?string $keepSessionId = null, bool $rotateRememberToken = true): int
    {
        $query = DB::table('sessions')->where('user_id', $user->getKey());
        if ($keepSessionId !== null) {
            $query->where('id', '!=', $keepSessionId);
        }
        $ended = $query->delete();

        if ($rotateRememberToken) {
            DB::table('users')->where('id', $user->getKey())->update(['remember_token' => Str::random(60)]);
        }

        return $ended;
    }

    /** End one session of the user (self-service "Sign out" on one device). */
    public function revokeOne(User $user, string $sessionId): bool
    {
        return DB::table('sessions')->where('user_id', $user->getKey())->where('id', $sessionId)->delete() > 0;
    }
}
