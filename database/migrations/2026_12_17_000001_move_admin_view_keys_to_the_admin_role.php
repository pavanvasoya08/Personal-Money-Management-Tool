<?php

use App\Models\User;
use App\Services\Logging\AuditLogger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Owner decision, 17 Dec 2026: the five administrative view keys (N-8 defaults: admin.users.view,
 * admin.users.view_profile, admin.users.view_status, admin.activity.view, admin.login_history.view) come with
 * the Admin system role instead of being granted per Admin. They are added to the admin role's
 * role_permissions and every Admin's per-Admin copies are removed (one audit entry per Admin). Every other
 * administrative key stays a per-Admin grant; Reserved keys stay with the Super Admin only.
 *
 * On a fresh database the tables are still empty here; RolePermissionSeeder then adds the role rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('slug', 'admin')->value('id');
        $keys = DB::table('permissions')->where('scope', 'admin')->where('admin_default', 1)->where('admin_grantable', 1)->pluck('id', 'key');
        if ($roleId === null || $keys->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($roleId, $keys): void {
            $now = now('UTC');
            DB::table('role_permissions')->insertOrIgnore($keys->values()->map(fn ($id) => [
                'role_id' => $roleId, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ])->all());

            $audit = app(AuditLogger::class);
            foreach (User::query()->where('user_type', 'admin')->orderBy('reference')->get() as $admin) {
                $removed = DB::table('admin_permission_grants')->where('user_id', $admin->getKey())->whereIn('permission_id', $keys->values()->all())->delete();
                $audit->log('admin.permissions_moved_to_role', null, $admin, 'admins', [
                    'permission_keys' => $keys->keys()->sort()->values()->all(),
                    'per_admin_copies_removed' => $removed,
                ]);
            }
        });
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('slug', 'admin')->value('id');
        $ids = DB::table('permissions')->where('scope', 'admin')->where('admin_default', 1)->where('admin_grantable', 1)->pluck('id');
        if ($roleId === null || $ids->isEmpty()) {
            return;
        }
        $super = DB::table('users')->where('user_type', 'super_admin')->value('id');

        DB::transaction(function () use ($roleId, $ids, $super): void {
            $now = now('UTC');
            // granted_by is required: without a Super Admin account the per-Admin copies cannot be written back.
            foreach ($super === null ? [] : DB::table('users')->where('user_type', 'admin')->pluck('id') as $adminId) {
                DB::table('admin_permission_grants')->insertOrIgnore($ids->map(fn ($id) => [
                    'user_id' => $adminId, 'permission_id' => $id, 'granted_by' => $super, 'granted_at' => $now,
                ])->all());
            }
            DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $ids->all())->delete();
        });
    }
};
