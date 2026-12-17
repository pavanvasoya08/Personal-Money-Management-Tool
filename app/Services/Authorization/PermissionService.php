<?php

namespace App\Services\Authorization;

use App\Enums\PermissionScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Module-level permissions from the approved catalogue (Roles & Permissions Matrix Final v1.0).
 *
 * - own-scope keys come from the user's role and act only on the holder's own workspace;
 * - admin-scope keys: the Super Admin holds them through the super-admin role; an Admin holds the five
 *   view keys that come with every Admin role (owner decision, 17 Dec 2026: the N-8 defaults, held through
 *   role_permissions of the system Admin role or a custom role for Admins) plus the keys the Super Admin granted to that Admin
 *   (admin_permission_grants, N-1); a Regular User holds none;
 * - self-service modules are always on for every active account (custom roles cannot remove them).
 *
 * No key grants access to another user's records: record-level ownership is checked separately by the
 * owner scopes and Policies, and nothing here bypasses it — including for the Super Admin.
 */
class PermissionService
{
    /** Self-service modules that every signed-in account always has (Matrix, Self-service modules). */
    public const ALWAYS_ON_MODULES = ['profile', 'security', 'sessions', 'login_history', 'my_activity', 'notifications', 'preferences', 'help'];

    /** @var array<string, array<string, true>> */
    private array $granted = [];

    /** @var array<string, string>|null key => scope */
    private ?array $catalogue = null;

    public function isCatalogueKey(string $key): bool
    {
        return isset($this->catalogue()[$key]);
    }

    public function allows(User $user, string $key): bool
    {
        if ($user->status !== 'active' || ! $this->isCatalogueKey($key)) {
            return false;
        }

        return isset($this->grantedKeys($user)[$key]);
    }

    /** @return list<string> */
    public function keysFor(User $user): array
    {
        return $user->status === 'active' ? array_keys($this->grantedKeys($user)) : [];
    }

    /** Forget cached keys, e.g. after a role or grant change within the same request. */
    public function flush(?User $user = null): void
    {
        if ($user === null) {
            $this->granted = [];
            $this->catalogue = null;
        } else {
            unset($this->granted[(string) $user->getKey()]);
        }
    }

    /** @return array<string, true> */
    private function grantedKeys(User $user): array
    {
        $id = (string) $user->getKey();

        return $this->granted[$id] ??= $this->loadGrantedKeys($user);
    }

    /** @return array<string, true> */
    private function loadGrantedKeys(User $user): array
    {
        $own = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $user->role_id)
            ->where('permissions.scope', PermissionScope::Own->value)
            ->pluck('permissions.key');

        $alwaysOn = DB::table('permissions')
            ->where('scope', PermissionScope::Own->value)
            ->whereIn('module', self::ALWAYS_ON_MODULES)
            ->pluck('key');

        $admin = match (true) {
            $user->isSuperAdmin() => DB::table('role_permissions')
                ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
                ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
                ->where('roles.slug', 'super-admin')
                ->where('role_permissions.role_id', $user->role_id)
                ->where('permissions.scope', PermissionScope::Admin->value)
                ->pluck('permissions.key'),
            $user->isAdmin() => DB::table('admin_permission_grants')
                ->join('permissions', 'permissions.id', '=', 'admin_permission_grants.permission_id')
                ->where('admin_permission_grants.user_id', $user->getKey())
                ->where('permissions.scope', PermissionScope::Admin->value)
                ->where('permissions.admin_grantable', true)
                ->pluck('permissions.key')
                ->merge($this->adminRoleKeys($user)),
            default => collect(),
        };

        return array_fill_keys([...$own->all(), ...$alwaysOn->all(), ...$admin->all()], true);
    }

    /**
     * The administrative keys that come with an Admin role (the system Admin role or a custom role for Admins):
     * only the role-level view keys (admin_default) held in role_permissions. A User role never holds admin keys.
     *
     * @return Collection<int, string>
     */
    private function adminRoleKeys(User $user): Collection
    {
        return DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')
            ->where('roles.user_type', 'admin')
            ->where('role_permissions.role_id', $user->role_id)
            ->where('permissions.scope', PermissionScope::Admin->value)
            ->where('permissions.admin_default', true)
            ->where('permissions.admin_grantable', true)
            ->pluck('permissions.key');
    }

    /** @return array<string, string> */
    private function catalogue(): array
    {
        return $this->catalogue ??= DB::table('permissions')->pluck('scope', 'key')->all();
    }
}
