<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * System role assignments: super-admin holds every key; admin and regular-user hold every own-scope key
 * and no admin-scope key (N-1, N-2). Custom roles are never touched. Missing pairs are added; nothing is
 * removed.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $roles = DB::table('roles')->whereIn('slug', ['super-admin', 'admin', 'regular-user'])->pluck('id', 'slug');
        $permissions = DB::table('permissions')->get(['id', 'scope']);

        $rows = [];
        foreach ($roles as $slug => $roleId) {
            foreach ($permissions as $permission) {
                if ($slug === 'super-admin' || $permission->scope === 'own') {
                    $rows[] = ['role_id' => $roleId, 'permission_id' => $permission->id, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('role_permissions')->insertOrIgnore($chunk);
        }
    }
}
