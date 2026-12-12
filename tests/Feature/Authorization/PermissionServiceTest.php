<?php

namespace Tests\Feature\Authorization;

use App\Models\Account;
use App\Models\Permission;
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
        $this->assertFalse($this->permissionService()->allows($admin, 'admin.users.view'), 'An Admin starts with no grants until the Super Admin grants them.');
        $this->assertFalse($this->permissionService()->allows($regular, 'admin.users.view'));

        $this->grantAdminKeys($admin, $super, 'admin.users.view', 'admin.users.view_profile', 'admin.users.view_status', 'admin.activity.view', 'admin.login_history.view');
        $this->assertTrue($this->permissionService()->allows($admin, 'admin.activity.view'));
        $this->assertFalse($this->permissionService()->allows($admin, 'admin.users.create'));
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
