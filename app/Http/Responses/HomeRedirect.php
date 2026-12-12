<?php

namespace App\Http\Responses;

use App\Models\User;
use App\Services\Authorization\PermissionService;

/**
 * Where an account lands after signing in (Matrix, Server-side enforcement — Login): the Super Admin on the
 * administration dashboard; an Admin there if it holds any administrative grant, otherwise on its personal
 * dashboard; a Regular User on the personal dashboard.
 */
final class HomeRedirect
{
    public static function for(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return route('admin.dashboard');
        }

        if ($user->isAdmin()) {
            $grants = array_filter(app(PermissionService::class)->keysFor($user), fn ($k) => str_starts_with($k, 'admin.'));
            if ($grants !== []) {
                return route('admin.dashboard');
            }
        }

        return route('workspace.dashboard');
    }
}
