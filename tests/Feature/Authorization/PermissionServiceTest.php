<?php

namespace Tests\Feature\Authorization;

use App\Models\Account;
use App\Models\Permission;
use App\Services\Accounts\AdminGrantManager;
use App\Services\Authorization\PermissionService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\DatabaseTestCase;

class PermissionServiceTest extends DatabaseTestCase
{
    private function permissionService(): PermissionService
    {
        return app(PermissionService::class);
    }

    private function grantAdminKeys($admin, $grantor, string ...$keys): void
    {
        foreach (Permission::query()->whereIn('key', $keys)->get() as $permission) {
            DB::table('admin_permission_grants')->insert(['user_id' => $admin->id, 'permission_id' => $permission->id, 'granted_by' => $grantor->id, 'granted_at' => now('UTC')]);
        }
        $this->permissionService()->flush($admin);
    }

    public function test_every_account_type_has_its_own_financial_workspace(): void
    {
        foreach (['super_admin', 'admin', 'regular'] as $type) {
            $user = $this->makeUser($type);
            $this->assertTrue($this->permissionService()->allows($user, 'transactions.create'), $type);
            $this->assertTrue($this->permissionService()->allows($user, 'transactions.perm_delete'), $type);
            $this->assertTrue($this->permissionService()->allows($user, 'profile.edit'), $type);
        }
    }

    public function test_administrative_keys_by_account_type(): void
    {
        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        $regular = $this->makeUser('regular');

        $this->assertCount(37, array_filter($this->permissionService()->keysFor($super), fn ($k) => str_starts_with($k, 'admin.')));
        // The five view keys come with the Admin role; everything else waits for a grant from the Super Admin.
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.users.view'));
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.activity.view'));
        $this->assertFalse($this->permissionService()->allows($admin, 'admin.users.create'));
        $this->assertFalse($this->permissionService()->allows($regular, 'admin.users.view'));

        $this->grantAdminKeys($admin, $super, 'admin.users.create');
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.users.create'));
    }

    public function test_the_five_admin_defaults_are_grantable_and_reserved_keys_are_not(): void
    {
        $this->assertEqualsCanonicalizing(
            ['admin.users.view', 'admin.users.view_profile', 'admin.users.view_status', 'admin.activity.view', 'admin.login_history.view'],
            Permission::query()->where('admin_default', true)->pluck('key')->all(),
        );

        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        $this->expectException(QueryException::class);
        $this->grantAdminKeys($admin, $super, 'admin.admins.permissions');
    }

    public function test_the_admin_role_holds_only_the_five_view_keys_and_they_cannot_be_revoked_per_admin(): void
    {
        $roleKeys = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', 'admin')->where('permissions.scope', 'admin')
            ->orderBy('permissions.key')->pluck('permissions.key')->all();
        $this->assertSame(['admin.activity.view', 'admin.login_history.view', 'admin.users.view', 'admin.users.view_profile', 'admin.users.view_status'], $roleKeys);
        $this->assertSame(0, DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', 'regular-user')->where('permissions.scope', 'admin')->count());

        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        $grants = app(AdminGrantManager::class);
        $this->assertNotContains('admin.users.view', array_keys($grants->grantable()));

        // Saving the page with nothing on keeps the role keys; sending them is ignored, not stored per Admin.
        $grants->sync($super, $admin, ['admin.users.view']);
        $grants->sync($super, $admin, []);
        $this->assertSame(0, DB::table('admin_permission_grants')->where('user_id', $admin->id)->count());
        $this->permissionService()->flush();
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.users.view'));

        $this->actingAs($super)->get('/admin/admins/'.$admin->reference.'/permissions')->assertOk()->assertSee('Every Admin has this through the Admin role');
    }

    public function test_the_migration_moves_existing_per_admin_copies_to_the_admin_role(): void
    {
        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        $roleId = DB::table('roles')->where('slug', 'admin')->value('id');
        $viewIds = DB::table('permissions')->where('admin_default', 1)->pluck('id');
        // The state before 17 Dec 2026: no admin keys on the role, the five defaults copied per Admin, plus one real grant.
        DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $viewIds)->delete();
        $this->grantAdminKeys($admin, $super, 'admin.users.view', 'admin.users.view_profile', 'admin.users.view_status', 'admin.activity.view', 'admin.login_history.view', 'admin.users.unlock');

        (require database_path('migrations/2026_12_17_000001_move_admin_view_keys_to_the_admin_role.php'))->up();
        $this->permissionService()->flush();

        $this->assertSame(5, DB::table('role_permissions')->where('role_id', $roleId)->whereIn('permission_id', $viewIds)->count());
        $left = DB::table('admin_permission_grants')->join('permissions', 'permissions.id', '=', 'admin_permission_grants.permission_id')->where('user_id', $admin->id)->pluck('key')->all();
        $this->assertSame(['admin.users.unlock'], $left);
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.users.view'));
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.users.unlock'));
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.permissions_moved_to_role', 'subject_user_id' => $admin->id]);
    }

    public function test_grants_can_only_go_to_admin_accounts(): void
    {
        $super = $this->makeUser('super_admin');

        $this->expectException(QueryException::class);
        $this->grantAdminKeys($this->makeUser('regular'), $super, 'admin.users.view');
    }

    public function test_inactive_accounts_have_no_permissions(): void
    {
        $user = $this->makeUser('regular', ['status' => 'suspended']);
        $this->assertSame([], $this->permissionService()->keysFor($user));
    }

    public function test_super_admin_has_no_access_to_another_users_financial_records(): void
    {
        $super = $this->makeUser('super_admin');
        $owner = $this->makeUser();
        $account = $this->makeCashAccount($owner);

        $this->assertNull(Account::ownedBy($super)->find($account->id));
        $this->assertFalse($account->isOwnedBy($super));
        $this->assertTrue(Gate::forUser($super)->allows('accounts.view'), 'The key covers the Super Admin\'s own accounts only.');
        $this->assertFalse(Gate::forUser($super)->allows('not.a.catalogue.key'));
    }
}
