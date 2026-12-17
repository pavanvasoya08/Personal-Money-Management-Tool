<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * System role assignments: super-admin holds every key; admin and regular-user hold every own-scope key
 * (N-2). The admin role also holds the five administrative view keys (admin_default; owner decision,
 * 17 Dec 2026); no other admin-scope key is ever on a role but super-admin's (N-1). Custom roles are never
 * touched. Missing pairs are added; nothing is removed.
 *
 * Once the Super Admin has changed the Admin or User system role (audit event role.updated), seeding again
 * respects that: only permissions added to the catalogue after the latest change are given to the role, so
 * a module the Super Admin switched off is never switched back on.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $roles = DB::table('roles')->whereIn('slug', ['super-admin', 'admin', 'regular-user'])->pluck('id', 'slug');

        $permissions = DB::table('permissions')->get(['id', 'scope', 'created_at', 'admin_default', 'admin_grantable']);
        $rows = [];
        foreach ($roles as $slug => $roleId) {
            $changedAt = $slug === 'super-admin' ? null
                : DB::table('audit_logs')->where('event', 'role.updated')->where('record_reference', $slug)->max('created_at');
            foreach ($permissions as $permission) {
                // The Admin role's administrative view keys are not switchable on the role page, so they are always kept.
                if ($slug === 'admin' && $permission->scope === 'admin' && $permission->admin_default && $permission->admin_grantable) {
                    $rows[] = ['role_id' => $roleId, 'permission_id' => $permission->id, 'created_at' => $now, 'updated_at' => $now];

                    continue;
                }
                if ($changedAt !== null && (string) $permission->created_at <= (string) $changedAt) {
                    continue;
                }
                if ($slug === 'super-admin' || $permission->scope === 'own') {
                    $rows[] = ['role_id' => $roleId, 'permission_id' => $permission->id, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        // Custom roles for Admins (17 Dec 2026) always carry the five administrative view keys as well.
        foreach (DB::table('roles')->where('user_type', 'admin')->where('is_system', 0)->pluck('id') as $roleId) {
            foreach ($permissions as $permission) {
                if ($permission->scope === 'admin' && $permission->admin_default && $permission->admin_grantable) {
                    $rows[] = ['role_id' => $roleId, 'permission_id' => $permission->id, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('role_permissions')->insertOrIgnore($chunk);
        }
    }
}
