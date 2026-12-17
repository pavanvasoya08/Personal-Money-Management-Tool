<?php

namespace Tests\Feature\Admin;

use App\Models\Role;
use App\Models\User;
use App\Services\Logging\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\DatabaseTestCase;

/** Matrix "Negative authorization tests" for the administration area (N-1, U-8, NA-42, NA-56, NA-59). */
class AdministrationAuthorizationTest extends DatabaseTestCase
{
    private User $super;

    private User $admin;

    private User $regular;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->super = $this->makeUser('super_admin');
        $this->admin = $this->makeUser('admin');
        $this->regular = $this->makeUser('regular');
        $this->grant($this->admin, ['admin.users.view', 'admin.users.view_profile', 'admin.users.view_status', 'admin.login_history.view', 'admin.activity.view']);
    }

    private function grant(User $admin, array $keys): void
    {
        foreach (DB::table('permissions')->whereIn('key', $keys)->pluck('id') as $id) {
            DB::table('admin_permission_grants')->insertOrIgnore(['user_id' => $admin->id, 'permission_id' => $id, 'granted_by' => $this->super->id, 'granted_at' => now('UTC')]);
        }
    }

    public function test_regular_users_cannot_enter_administration(): void
    {
        foreach (['/admin', '/admin/users', '/admin/admins', '/admin/roles', '/admin/settings', '/admin/login-history', '/admin/activity', '/admin/audit', '/admin/users/'.$this->regular->reference] as $url) {
            $this->actingAs($this->regular)->get($url)->assertForbidden();
        }
        $this->actingAs($this->regular)->post('/admin/accounts/'.$this->regular->reference.'/status', ['status' => 'inactive'])->assertForbidden();
    }

    public function test_an_admin_sees_only_what_it_was_granted(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk();
        $this->actingAs($this->admin)->get('/admin/users')->assertOk()->assertSee($this->regular->full_name);
        $this->actingAs($this->admin)->get('/admin/users/'.$this->regular->reference)->assertOk();
        $this->actingAs($this->admin)->get('/admin/login-history')->assertOk();
        $this->actingAs($this->admin)->get('/admin/activity')->assertOk();

        $this->actingAs($this->admin)->get('/admin/audit')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/settings')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/roles')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/admins')->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/users/'.$this->regular->reference.'/edit')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/accounts/'.$this->regular->reference.'/status', ['status' => 'inactive'])->assertForbidden();
        $this->assertSame('active', $this->regular->refresh()->status);
    }

    public function test_admin_user_lists_never_include_admins_or_the_super_admin(): void
    {
        // The signed-in Admin's own name is in the page header, so the list is checked by reference.
        $this->actingAs($this->admin)->get('/admin/users')->assertOk()->assertDontSee($this->super->reference)->assertDontSee($this->admin->reference)->assertDontSee($this->super->full_name);
        $this->actingAs($this->admin)->get('/admin/users/'.$this->super->reference)->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/users/'.$this->admin->reference)->assertNotFound();
    }

    public function test_nobody_can_modify_the_super_admin_account_from_administration(): void
    {
        $this->grant($this->admin, ['admin.users.status', 'admin.users.unlock', 'admin.users.password_reset', 'admin.users.revoke_sessions', 'admin.users.delete']);
        $ref = $this->super->reference;

        foreach ([$this->admin, $this->super] as $actor) {
            $this->actingAs($actor)->post("/admin/accounts/{$ref}/status", ['status' => 'inactive'])->assertNotFound();
            $this->actingAs($actor)->post("/admin/accounts/{$ref}/revoke-sessions")->assertNotFound();
            $this->actingAs($actor)->delete("/admin/accounts/{$ref}", ['confirmation' => $this->super->email])->assertNotFound();
        }
        $this->assertSame('active', $this->super->refresh()->status);
    }

    public function test_granted_user_management_acts_on_regular_users_only(): void
    {
        $this->grant($this->admin, ['admin.users.status']);
        $other = $this->makeUser('admin');

        $this->actingAs($this->admin)->post('/admin/accounts/'.$this->regular->reference.'/status', ['status' => 'inactive'])->assertRedirect();
        $this->assertSame('inactive', $this->regular->refresh()->status);

        $this->actingAs($this->admin)->post('/admin/accounts/'.$other->reference.'/status', ['status' => 'inactive'])->assertForbidden();
        $this->assertSame('active', $other->refresh()->status);
    }

    public function test_an_admin_cannot_act_on_its_own_account_or_grant_permissions(): void
    {
        $this->grant($this->admin, ['admin.users.status']);

        $this->actingAs($this->admin)->post('/admin/accounts/'.$this->admin->reference.'/status', ['status' => 'inactive'])->assertForbidden();
        $this->actingAs($this->admin)->get('/admin/admins/'.$this->admin->reference.'/permissions')->assertForbidden();
        $this->actingAs($this->admin)->put('/admin/admins/'.$this->admin->reference.'/permissions', ['permissions' => ['admin.audit.view']])->assertForbidden();
        $this->assertFalse(DB::table('admin_permission_grants')->join('permissions', 'permissions.id', '=', 'permission_id')->where('user_id', $this->admin->id)->where('key', 'admin.audit.view')->exists());
    }

    public function test_reserved_keys_cannot_be_granted_even_by_the_super_admin(): void
    {
        $this->actingAs($this->super)->put('/admin/admins/'.$this->admin->reference.'/permissions', ['permissions' => ['admin.users.view', 'admin.users.reset_2fa']])
            ->assertSessionHasErrors('permissions');

        $this->assertFalse(DB::table('admin_permission_grants')->join('permissions', 'permissions.id', '=', 'permission_id')->where('user_id', $this->admin->id)->where('key', 'admin.users.reset_2fa')->exists());
    }

    public function test_grants_and_revocations_are_audited_and_apply_on_the_next_request(): void
    {
        $url = '/admin/accounts/'.$this->regular->reference.'/unlock';
        $this->actingAs($this->admin)->post($url)->assertForbidden();

        $keys = ['admin.users.view', 'admin.users.view_profile', 'admin.users.view_status', 'admin.login_history.view', 'admin.activity.view', 'admin.users.unlock'];
        $this->actingAs($this->super)->put('/admin/admins/'.$this->admin->reference.'/permissions', ['permissions' => $keys])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.permission_granted', 'subject_user_id' => $this->admin->id]);
        $this->actingAs($this->admin)->post($url)->assertRedirect();

        array_pop($keys);
        $this->actingAs($this->super)->put('/admin/admins/'.$this->admin->reference.'/permissions', ['permissions' => $keys])->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.permission_revoked', 'subject_user_id' => $this->admin->id]);
        $this->actingAs($this->admin)->post($url)->assertForbidden();
    }

    public function test_workspace_switching_grants_nothing(): void
    {
        // Every account type has its own workspace; switching to it never opens administration and vice versa.
        $this->actingAs($this->regular)->get('/my/dashboard')->assertOk();
        $this->actingAs($this->admin)->get('/my/dashboard')->assertOk();
        $this->actingAs($this->super)->get('/my/dashboard')->assertOk();
        // A new Admin has only what the Admin role gives (the five view keys): the audit log stays closed.
        $bare = $this->makeUser('admin');
        $this->actingAs($bare)->get('/admin/users')->assertOk();
        $this->actingAs($bare)->get('/admin/audit')->assertForbidden();
        $this->actingAs($bare)->get('/admin/users/create')->assertForbidden();
    }

    public function test_the_admin_activity_and_login_screens_never_show_ip_device_or_description(): void
    {
        DB::table('login_histories')->insert(['id' => (string) Str::ulid(), 'user_id' => $this->regular->id, 'event' => 'login_success', 'ip_address' => '203.0.113.77', 'user_agent' => 'FixtureBrowser/9.9', 'created_at' => now('UTC')]);
        app(ActivityLogger::class)->log($this->regular, 'profile.updated', 'profile', 'Secret description 4471', $this->regular, adminVisible: true, safeReference: 'USR-REF');

        $this->actingAs($this->super)->get('/admin/login-history')->assertOk()->assertSee($this->regular->full_name)->assertDontSee('203.0.113.77')->assertDontSee('FixtureBrowser');
        $this->actingAs($this->super)->get('/admin/activity')->assertOk()->assertSee('Profile updated')->assertDontSee('Secret description 4471')->assertDontSee('203.0.113.77');
        $this->actingAs($this->super)->get('/admin/users/'.$this->regular->reference)->assertOk()->assertDontSee('203.0.113.77')->assertDontSee('Secret description 4471');

        $this->assertDatabaseHas('audit_logs', ['event' => 'admin.activity_viewed', 'actor_id' => $this->super->id]);
    }

    public function test_a_granted_admin_creates_and_edits_users_but_never_admins(): void
    {
        Notification::fake();
        $this->grant($this->admin, ['admin.users.view', 'admin.users.view_profile', 'admin.users.create', 'admin.users.edit']);

        $this->actingAs($this->admin)->get('/admin/users/create')->assertOk()->assertDontSee('name="role_id"', false);
        $this->actingAs($this->admin)->post('/admin/users', ['full_name' => 'Fixture Created', 'email' => 'created.by.admin@example.test'])->assertRedirect();
        $created = User::query()->where('email', 'created.by.admin@example.test')->sole();
        $this->assertTrue($created->isRegularUser());
        $this->assertSame(Role::query()->where('slug', 'regular-user')->value('id'), $created->role_id);

        $this->actingAs($this->admin)->get('/admin/users/'.$this->regular->reference.'/edit')->assertOk();
        $this->actingAs($this->admin)->put('/admin/users/'.$this->regular->reference, ['full_name' => 'Fixture Renamed', 'email' => $this->regular->email])->assertRedirect();
        $this->assertSame('Fixture Renamed', $this->regular->refresh()->full_name);

        // Admin accounts and the Super Admin stay out of reach.
        $this->actingAs($this->admin)->get('/admin/admins/create')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/admins', ['full_name' => 'X', 'email' => 'new.admin@example.test'])->assertForbidden();
        $other = $this->makeUser('admin');
        $this->actingAs($this->admin)->put('/admin/admins/'.$other->reference, ['full_name' => 'X', 'email' => $other->email])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'new.admin@example.test']);
    }

    public function test_an_admin_without_the_grants_cannot_create_or_edit_users(): void
    {
        $this->grant($this->admin, ['admin.users.view', 'admin.users.view_profile']);
        $this->actingAs($this->admin)->get('/admin/users/create')->assertForbidden();
        $this->actingAs($this->admin)->put('/admin/users/'.$this->regular->reference, ['full_name' => 'X', 'email' => $this->regular->email])->assertForbidden();
        $this->assertNotSame('X', $this->regular->refresh()->full_name);
    }
}
