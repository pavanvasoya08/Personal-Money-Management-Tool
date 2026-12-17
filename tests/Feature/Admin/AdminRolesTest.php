<?php

namespace Tests\Feature\Admin;

use App\Http\Responses\HomeRedirect;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\DatabaseTestCase;

/**
 * Custom roles for Admins (owner decision, 17 Dec 2026): some Admins do administration work only, others also
 * manage their own finances. Only the Super Admin creates, edits, deletes and assigns them.
 */
class AdminRolesTest extends DatabaseTestCase
{
    private const VIEW_KEYS = ['admin.activity.view', 'admin.login_history.view', 'admin.users.view', 'admin.users.view_profile', 'admin.users.view_status'];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function adminOnlyRole(User $super): Role
    {
        $this->actingAs($super)->post('/admin/roles', ['name' => 'Administration only', 'for' => 'admin', 'permissions' => []])->assertRedirect();

        return Role::query()->where('name', 'Administration only')->firstOrFail();
    }

    private function roleKeys(Role $role, string $scope): array
    {
        return DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $role->id)->where('permissions.scope', $scope)->orderBy('permissions.key')->pluck('permissions.key')->all();
    }

    private function permissions(): PermissionService
    {
        $service = app(PermissionService::class);
        $service->flush();

        return $service;
    }

    public function test_the_super_admin_creates_a_role_for_admins_that_carries_only_the_view_keys(): void
    {
        $role = $this->adminOnlyRole($this->makeUser('super_admin'));

        $this->assertSame('admin', $role->user_type->value);
        $this->assertFalse($role->is_system);
        $this->assertSame(self::VIEW_KEYS, $this->roleKeys($role, 'admin'));
        $this->assertNotContains('transactions.view', $this->roleKeys($role, 'own'));
        $this->assertContains('profile.edit', $this->roleKeys($role, 'own'), 'Self-service modules are always on.');
        $this->assertDatabaseHas('audit_logs', ['event' => 'role.created']);
    }

    public function test_an_administration_only_admin_has_no_finances_and_lands_on_administration(): void
    {
        $super = $this->makeUser('super_admin');
        $role = $this->adminOnlyRole($super);

        $this->actingAs($super)->post('/admin/admins', ['full_name' => 'Admin Only', 'email' => 'adminonly@example.test', 'role_id' => $role->id, 'send_welcome' => '0'])->assertRedirect();
        $only = User::query()->where('email', 'adminonly@example.test')->firstOrFail();
        $this->assertSame($role->id, $only->role_id);

        $permissions = $this->permissions();
        $this->assertTrue($permissions->allows($only, 'admin.users.view'));
        $this->assertFalse($permissions->allows($only, 'transactions.view'));
        $this->assertFalse($permissions->allows($only, 'dashboard.view'));
        $this->assertTrue($permissions->allows($only, 'profile.edit'));

        $this->assertSame(route('admin.dashboard'), HomeRedirect::for($only));
        $this->actingAs($only)->get('/my/dashboard')->assertForbidden();
        $this->actingAs($only)->get('/my/transactions')->assertForbidden();
        $this->actingAs($only)->get('/admin')->assertOk()->assertDontSee('My finances');

        // An Admin on the system Admin role still manages their own finances and sees the switcher.
        $finances = $this->makeUser('admin');
        $this->assertTrue($this->permissions()->allows($finances, 'transactions.view'));
        $this->actingAs($finances)->get('/admin')->assertOk()->assertSee('My finances');
    }

    public function test_only_the_super_admin_gives_an_admin_another_admin_role(): void
    {
        $super = $this->makeUser('super_admin');
        $role = $this->adminOnlyRole($super);
        $admin = $this->makeUser('admin');
        $other = $this->makeUser('admin');
        foreach (DB::table('permissions')->whereIn('key', ['admin.users.assign_role', 'admin.users.edit'])->pluck('id') as $id) {
            DB::table('admin_permission_grants')->insert(['user_id' => $other->id, 'permission_id' => $id, 'granted_by' => $super->id, 'granted_at' => now('UTC')]);
        }

        $this->actingAs($other)->put('/admin/accounts/'.$admin->reference.'/role', ['role_id' => $role->id])->assertForbidden();
        $this->assertNotSame($role->id, $admin->refresh()->role_id);

        $this->actingAs($super)->put('/admin/accounts/'.$admin->reference.'/role', ['role_id' => $role->id])->assertRedirect();
        $this->assertSame($role->id, $admin->refresh()->role_id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.role_assigned', 'subject_user_id' => $admin->id, 'module' => 'admins']);
        $this->assertFalse($this->permissions()->allows($admin, 'transactions.view'));

        // Back to the system Admin role: the finances come back.
        $this->actingAs($super)->put('/admin/accounts/'.$admin->reference.'/role', ['role_id' => Role::query()->where('slug', 'admin')->value('id')])->assertRedirect();
        $this->assertTrue($this->permissions()->allows($admin->refresh(), 'transactions.view'));
    }

    public function test_user_roles_and_admin_roles_never_mix(): void
    {
        $super = $this->makeUser('super_admin');
        $adminRole = $this->adminOnlyRole($super);
        $regular = $this->makeUser('regular');
        $admin = $this->makeUser('admin');

        $this->actingAs($super)->put('/admin/accounts/'.$regular->reference.'/role', ['role_id' => $adminRole->id])->assertSessionHasErrors('role_id');
        $this->actingAs($super)->put('/admin/accounts/'.$admin->reference.'/role', ['role_id' => Role::query()->where('slug', 'regular-user')->value('id')])->assertSessionHasErrors('role_id');
        $this->actingAs($super)->post('/admin/users', ['full_name' => 'X', 'email' => 'x@example.test', 'role_id' => $adminRole->id, 'send_welcome' => '0'])->assertSessionHasErrors('role_id');
        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);
    }

    public function test_an_admin_with_role_permissions_cannot_create_change_or_delete_roles_for_admins(): void
    {
        $super = $this->makeUser('super_admin');
        $role = $this->adminOnlyRole($super);
        $admin = $this->makeUser('admin');
        foreach (DB::table('permissions')->whereIn('key', ['admin.roles.view', 'admin.roles.create', 'admin.roles.edit', 'admin.roles.delete'])->pluck('id') as $id) {
            DB::table('admin_permission_grants')->insert(['user_id' => $admin->id, 'permission_id' => $id, 'granted_by' => $super->id, 'granted_at' => now('UTC')]);
        }

        $this->actingAs($admin)->post('/admin/roles', ['name' => 'Sneaky', 'for' => 'admin', 'permissions' => []])->assertSessionHasErrors('for');
        $this->assertDatabaseMissing('roles', ['name' => 'Sneaky']);
        $this->actingAs($admin)->put('/admin/roles/'.$role->slug, ['name' => 'Renamed', 'permissions' => ['transactions.view']])->assertSessionHasErrors('role');
        $this->actingAs($admin)->delete('/admin/roles/'.$role->slug)->assertSessionHasErrors('role');
        $this->assertDatabaseHas('roles', ['id' => $role->id, 'name' => 'Administration only']);

        // User roles still work for that Admin.
        $this->actingAs($admin)->post('/admin/roles', ['name' => 'Viewer', 'permissions' => ['transactions.view']])->assertRedirect();
        $this->assertSame('regular', Role::query()->where('name', 'Viewer')->firstOrFail()->user_type->value);
    }

    public function test_editing_a_role_for_admins_keeps_its_view_keys_and_an_assigned_role_is_not_deleted(): void
    {
        $super = $this->makeUser('super_admin');
        $role = $this->adminOnlyRole($super);

        $this->actingAs($super)->put('/admin/roles/'.$role->slug, ['name' => 'Administration only', 'permissions' => ['notes.view']])->assertRedirect();
        $this->assertSame(self::VIEW_KEYS, $this->roleKeys($role, 'admin'));
        $this->assertContains('notes.view', $this->roleKeys($role, 'own'));
        $this->actingAs($super)->put('/admin/roles/'.$role->slug, ['name' => 'Administration only', 'permissions' => ['admin.users.create']])->assertSessionHasErrors('permissions');

        $admin = $this->makeUser('admin');
        $admin->forceFill(['role_id' => $role->id])->save();
        $this->actingAs($super)->delete('/admin/roles/'.$role->slug)->assertSessionHasErrors('role');
        $this->assertDatabaseHas('roles', ['id' => $role->id]);
    }
}
