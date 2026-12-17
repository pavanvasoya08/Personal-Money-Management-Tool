<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\Logging\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * The Super Admin's per-Admin administrative grants (N-1). Only Grantable admin-scope keys; a Reserved
 * or own-scope key is refused (422, and the database procedure refuses it too). Every grant and revocation
 * is audited and applies from the Admin's next request.
 *
 * The five view keys of N-8 (admin_default) come with the Admin role instead (owner decision, 17 Dec 2026):
 * they are not granted per Admin, and when they are sent with a grant change they are ignored.
 */
final class AdminGrantManager
{
    public function __construct(private readonly AuditLogger $audit, private readonly PermissionService $permissions) {}

    /** @return array<string, string> grantable key => description, ordered by key */
    public function grantable(): array
    {
        return DB::table('permissions')->where('scope', 'admin')->where('admin_grantable', 1)->where('admin_default', 0)->orderBy('key')->pluck('description', 'key')->all();
    }

    /** @return list<string> the keys every Admin holds through the Admin role */
    public function fromRole(): array
    {
        return DB::table('permissions')->where('scope', 'admin')->where('admin_grantable', 1)->where('admin_default', 1)->orderBy('key')->pluck('key')->all();
    }

    /** @return list<string> */
    public function granted(User $admin): array
    {
        return DB::table('admin_permission_grants')->join('permissions', 'permissions.id', '=', 'admin_permission_grants.permission_id')
            ->where('admin_permission_grants.user_id', $admin->getKey())->where('permissions.admin_default', 0)->orderBy('permissions.key')->pluck('permissions.key')->all();
    }

    /**
     * Replace the Admin's grants with $keys.
     *
     * @param  list<string>  $keys
     * @return array{granted: list<string>, revoked: list<string>}
     */
    public function sync(User $actor, User $admin, array $keys): array
    {
        if (! $actor->isSuperAdmin()) {
            throw new LogicException('Only the Super Admin manages administrative grants (N-1).');
        }
        if (! $admin->isAdmin()) {
            throw new LogicException('Administrative grants can be given only to Admin accounts.');
        }

        $keys = array_values(array_diff(array_unique($keys), $this->fromRole()));
        $grantable = $this->grantable();
        $refused = array_values(array_diff($keys, array_keys($grantable)));
        if ($refused !== []) {
            throw ValidationException::withMessages(['permissions' => 'These permissions cannot be granted to an Admin: '.implode(', ', $refused).'.']);
        }

        $current = $this->granted($admin);
        $grant = array_values(array_diff($keys, $current));
        $revoke = array_values(array_diff($current, $keys));

        DB::transaction(function () use ($actor, $admin, $grant, $revoke): void {
            $ids = DB::table('permissions')->whereIn('key', [...$grant, ...$revoke])->pluck('id', 'key');
            $now = now('UTC');
            foreach ($grant as $key) {
                DB::table('admin_permission_grants')->insert(['user_id' => $admin->getKey(), 'permission_id' => $ids[$key], 'granted_by' => $actor->getKey(), 'granted_at' => $now]);
                $this->audit->log('admin.permission_granted', $actor, $admin, 'admins', ['permission_key' => $key, 'source' => 'super_admin']);
            }
            foreach ($revoke as $key) {
                DB::table('admin_permission_grants')->where('user_id', $admin->getKey())->where('permission_id', $ids[$key])->delete();
                $this->audit->log('admin.permission_revoked', $actor, $admin, 'admins', ['permission_key' => $key]);
            }
        });

        $this->permissions->flush($admin);

        return ['granted' => $grant, 'revoked' => $revoke];
    }
}
