<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

/**
 * The three system roles are read-only for everyone, the Super Admin included (Matrix section C; owner
 * confirmed 12 Dec 2026). Custom User roles stay editable.
 */
class SystemRolesTest extends DatabaseTestCase
{
    private function permissionCount(string $slug): int
    {
        return DB::table('role_permissions')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', $slug)->count();
    }

    public function test_nobody_can_change_or_delete_a_system_role(): void
    {
        $super = $this->makeUser('super_admin');
        foreach (['regular-user', 'admin', 'super-admin'] as $slug) {
            $before = $this->permissionCount($slug);
            $role = Role::query()->where('slug', $slug)->sole();

            $this->actingAs($super)->get('/admin/roles/'.$slug)->assertOk()->assertSee('its permissions are fixed');
            $this->actingAs($super)->put('/admin/roles/'.$slug, ['name' => $role->name, 'permissions' => []])->assertSessionHasErrors('role');
            $this->actingAs($super)->delete('/admin/roles/'.$slug)->assertSessionHasErrors('role');

            $this->assertSame($before, $this->permissionCount($slug), $slug);
        }
        $this->actingAs($super)->get('/admin/roles')->assertOk()->assertDontSee('Edit permissions');
    }

    public function test_custom_roles_stay_editable_by_the_super_admin(): void
    {
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->post('/admin/roles', ['name' => 'Fixture tracker', 'permissions' => ['transactions.view', 'transactions.create']])->assertRedirect();
        $role = Role::query()->where('name', 'Fixture tracker')->sole();

        $this->actingAs($super)->put('/admin/roles/'.$role->slug, ['name' => 'Fixture tracker', 'permissions' => ['transactions.view']])->assertRedirect();
        $this->assertFalse($role->permissions()->where('permissions.key', 'transactions.create')->exists());
        $this->actingAs($super)->get('/admin/roles')->assertOk()->assertSee('Edit permissions');
    }
}
