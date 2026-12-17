<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Services\Authorization\PermissionService;
use Database\Seeders\Reference\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/**
 * Owner approval (12 Dec 2026): the Super Admin may change the workspace permissions of the Admin and User
 * system roles. The Super Admin role stays fixed; system roles keep their names and are never deleted.
 */
class SystemRolesTest extends DatabaseTestCase
{
    /** Every own-scope key the role holds now, minus the given ones. @return list<string> */
    private function keysWithout(string $slug, array $remove): array
    {
        return DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', $slug)->where('permissions.scope', 'own')
            ->whereNotIn('permissions.key', $remove)->pluck('permissions.key')->all();
    }

    private function roleHas(string $slug, string $key): bool
    {
        return DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', $slug)->where('permissions.key', $key)->exists();
    }

    public function test_the_super_admin_changes_the_user_system_role(): void
    {
        $super = $this->makeUser('super_admin');
        $user = $this->makeUser();
        $this->assertTrue(app(PermissionService::class)->allows($user, 'transactions.delete'));

        $keys = $this->keysWithout('regular-user', ['transactions.delete', 'budgets.view', 'budgets.create', 'budgets.edit', 'budgets.delete', 'budgets.restore', 'budgets.perm_delete', 'budgets.export']);
        $this->actingAs($super)->get('/admin/roles/regular-user')->assertOk()->assertSee('changes apply to every account');
        $this->actingAs($super)->put('/admin/roles/regular-user', ['name' => 'Renamed', 'description' => 'Fixture description', 'permissions' => $keys])->assertRedirect();

        $role = Role::query()->where('slug', 'regular-user')->sole();
        $this->assertSame('Regular User', $role->name, 'A system role keeps its name.');
        $this->assertFalse($this->roleHas('regular-user', 'transactions.delete'));
        $this->assertFalse($this->roleHas('regular-user', 'budgets.view'));
        $this->assertTrue($this->roleHas('regular-user', 'profile.view'), 'Self-service modules are always kept.');
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.updated', 'record_reference' => 'regular-user']);

        app(PermissionService::class)->flush();
        $this->assertFalse(app(PermissionService::class)->allows($user, 'transactions.delete'));
        $this->assertTrue(app(PermissionService::class)->allows($user, 'transactions.view'));
    }

    public function test_the_admin_system_role_page_changes_workspace_permissions_only(): void
    {
        $super = $this->makeUser('super_admin');
        $keys = $this->keysWithout('admin', ['notes.view', 'notes.create', 'notes.edit', 'notes.delete', 'notes.restore', 'notes.perm_delete', 'notes.export']);

        $this->actingAs($super)->put('/admin/roles/admin', ['name' => 'Admin', 'permissions' => [...$keys, 'admin.users.view']])->assertSessionHasErrors('permissions');
        $this->actingAs($super)->put('/admin/roles/admin', ['name' => 'Admin', 'permissions' => $keys])->assertRedirect();
        $this->assertFalse($this->roleHas('admin', 'notes.view'));
        // The five administrative view keys come with the Admin role (17 Dec 2026) and stay when the role is saved;
        // no other administrative key can be put on it.
        $this->assertTrue($this->roleHas('admin', 'admin.users.view'));
        $this->assertFalse($this->roleHas('admin', 'admin.users.create'));
    }

    public function test_the_super_admin_role_stays_fixed_and_system_roles_are_never_deleted(): void
    {
        $super = $this->makeUser('super_admin');
        $before = DB::table('role_permissions')->where('role_id', $super->role_id)->count();

        $this->actingAs($super)->put('/admin/roles/super-admin', ['name' => 'Super Admin', 'permissions' => []])->assertSessionHasErrors('role');
        $this->actingAs($super)->delete('/admin/roles/regular-user')->assertSessionHasErrors('role');
        $this->assertSame($before, DB::table('role_permissions')->where('role_id', $super->role_id)->count());
        $this->assertDatabaseHas('roles', ['slug' => 'regular-user']);
    }

    public function test_an_admin_with_role_permissions_cannot_change_system_roles(): void
    {
        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        foreach (DB::table('permissions')->whereIn('key', ['admin.roles.view', 'admin.roles.edit'])->pluck('id') as $id) {
            DB::table('admin_permission_grants')->insert(['user_id' => $admin->id, 'permission_id' => $id, 'granted_by' => $super->id, 'granted_at' => now('UTC')]);
        }

        $this->actingAs($admin)->put('/admin/roles/regular-user', ['name' => 'Regular User', 'permissions' => []])->assertSessionHasErrors('role');
        $this->assertTrue($this->roleHas('regular-user', 'transactions.delete'));
    }

    public function test_seeding_again_keeps_the_super_admins_changes(): void
    {
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->put('/admin/roles/regular-user', ['name' => 'Regular User', 'permissions' => $this->keysWithout('regular-user', ['notes.view', 'notes.create', 'notes.edit', 'notes.delete', 'notes.restore', 'notes.perm_delete', 'notes.export'])])->assertRedirect();
        $this->assertFalse($this->roleHas('regular-user', 'notes.view'));

        $this->seed(RolePermissionSeeder::class);

        $this->assertFalse($this->roleHas('regular-user', 'notes.view'), 'A module the Super Admin switched off stays off.');
        $this->assertTrue($this->roleHas('admin', 'notes.view'), 'Roles nobody changed are still completed by the seeder.');
    }
}
