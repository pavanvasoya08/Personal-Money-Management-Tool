<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Authorization\PermissionService;

/**
 * Who may act on which account from the administration area (Matrix, Administration modules; N-1, U-8).
 *
 * - A Regular User target uses the admin.users.* keys; an Admin target uses the Reserved admin.admins.* keys
 *   (so only the Super Admin); the Super Admin account is never a target; one's own account is managed
 *   through My Profile, never here.
 * - The key is checked through PermissionService on every request: a revoked grant stops working at once.
 * - Nothing here reaches financial data; these abilities cover account and security details only.
 */
class UserAccountPolicy
{
    public function __construct(private readonly PermissionService $permissions) {}

    private const KEYS = [
        // ability => [key for a Regular User target, key for an Admin target]
        'view' => ['admin.users.view_profile', 'admin.admins.view'],
        'viewStatus' => ['admin.users.view_status', 'admin.admins.view'],
        'update' => ['admin.users.edit', 'admin.admins.edit'],
        'changeStatus' => ['admin.users.status', 'admin.admins.status'],
        'unlock' => ['admin.users.unlock', 'admin.admins.status'],
        'sendPasswordReset' => ['admin.users.password_reset', 'admin.admins.edit'],
        'revokeSessions' => ['admin.users.revoke_sessions', 'admin.admins.status'],
        'resetTwoFactor' => ['admin.users.reset_2fa', 'admin.admins.edit'],
        // An Admin's role (17 Dec 2026) is changed by the Super Admin only: admin.admins.edit is Reserved.
        'assignRole' => ['admin.users.assign_role', 'admin.admins.edit'],
        'delete' => ['admin.users.delete', 'admin.admins.delete'],
        'managePermissions' => [null, 'admin.admins.permissions'],
    ];

    public function view(User $actor, User $target): bool
    {
        return $this->decide('view', $actor, $target);
    }

    public function viewStatus(User $actor, User $target): bool
    {
        return $this->decide('viewStatus', $actor, $target);
    }

    public function update(User $actor, User $target): bool
    {
        return $this->decide('update', $actor, $target);
    }

    public function changeStatus(User $actor, User $target): bool
    {
        return $this->decide('changeStatus', $actor, $target);
    }

    public function unlock(User $actor, User $target): bool
    {
        return $this->decide('unlock', $actor, $target);
    }

    public function sendPasswordReset(User $actor, User $target): bool
    {
        return $this->decide('sendPasswordReset', $actor, $target);
    }

    public function revokeSessions(User $actor, User $target): bool
    {
        return $this->decide('revokeSessions', $actor, $target);
    }

    public function resetTwoFactor(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin() && $this->decide('resetTwoFactor', $actor, $target);
    }

    public function assignRole(User $actor, User $target): bool
    {
        return $this->decide('assignRole', $actor, $target);
    }

    public function delete(User $actor, User $target): bool
    {
        return $this->decide('delete', $actor, $target);
    }

    public function managePermissions(User $actor, User $target): bool
    {
        return $actor->isSuperAdmin() && $this->decide('managePermissions', $actor, $target);
    }

    private function decide(string $ability, User $actor, User $target): bool
    {
        if ($target->isSuperAdmin() || $actor->is($target) || ! $actor->user_type?->hasAdministrationWorkspace()) {
            return false;
        }

        [$regularKey, $adminKey] = self::KEYS[$ability];
        $key = $target->isRegularUser() ? $regularKey : ($target->isAdmin() ? $adminKey : null);

        return $key !== null && $this->permissions->allows($actor, $key);
    }
}
