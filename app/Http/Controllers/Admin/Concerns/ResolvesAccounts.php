<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\User;

trait ResolvesAccounts
{
    /** An account by display reference, limited to the user type of the screen. The Super Admin is never found. */
    protected function account(string $reference, ?string $type = null): User
    {
        return User::query()
            ->where('reference', $reference)
            ->where('user_type', '!=', 'super_admin')
            ->when($type !== null, fn ($q) => $q->where('user_type', $type))
            ->firstOrFail();
    }
}
