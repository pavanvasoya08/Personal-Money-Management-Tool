<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Notifications\Security\SetPasswordLink;
use App\Services\Authorization\PermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\Concerns\SignsIn;
use Tests\DatabaseTestCase;

class AccountProvisioningTest extends DatabaseTestCase
{
    use SignsIn;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_the_install_command_creates_exactly_one_super_admin_without_a_password(): void
    {
        $this->artisan('pmm:install-super-admin', ['--name' => 'Fixture Owner', '--email' => 'owner@example.test'])
            ->expectsConfirmation('Create the Super Admin account for owner@example.test?', 'yes')
            ->assertSuccessful();

        $owner = User::query()->where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue($owner->isSuperAdmin());
        $this->assertMatchesRegularExpression('/^USR-\d{6}$/', $owner->reference);
        $this->assertNull($owner->email_verified_at);
        $this->assertDatabaseHas('user_settings', ['user_id' => $owner->id, 'timezone' => 'Asia/Kolkata', 'fy_start_month' => 4, 'email_budget_alerts' => 1, 'email_goal_achieved' => 1]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'subject_user_id' => $owner->id, 'actor_type' => 'system']);
        Notification::assertSentTo($owner, SetPasswordLink::class);

        // Nobody knows a password: the fixture password does not work and the account is not activated.
        $this->submitLogin('owner@example.test', self::$fixturePassword)->assertSessionHasErrors('email');

        $this->artisan('pmm:install-super-admin', ['--name' => 'Second', '--email' => 'second@example.test'])->assertFailed();
        $this->assertSame(1, User::query()->where('user_type', 'super_admin')->count());
    }

    public function test_super_admin_creates_a_regular_user_who_activates_by_setting_a_password(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/admin/users', ['full_name' => 'Fixture Person', 'email' => 'Person@Example.test', 'mobile' => '+91 98200 12345', 'status' => 'active', 'send_welcome' => '1'])
            ->assertRedirect();

        $user = User::query()->where('email', 'person@example.test')->firstOrFail();
        $this->assertTrue($user->isRegularUser());
        $this->assertSame('regular-user', $user->role->slug);
        $this->assertSame($super->id, $user->created_by);
        $this->assertDatabaseHas('user_settings', ['user_id' => $user->id, 'timezone' => 'Asia/Kolkata']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'user.created', 'actor_id' => $super->id, 'subject_user_id' => $user->id]);
        Notification::assertSentTo($user, SetPasswordLink::class);

        $this->post('/logout');
        $token = Password::broker('invitations')->createToken($user);
        $this->get('/set-password/'.$token.'?email='.urlencode($user->email))->assertOk()->assertSee('Set your password');
        $this->post('/set-password', ['token' => $token, 'email' => $user->email, 'password' => 'New-pass-2026x', 'password_confirmation' => 'New-pass-2026x'])
            ->assertRedirect(route('login'));

        $this->assertNotNull($user->refresh()->email_verified_at);
        $this->submitLogin($user->email, 'New-pass-2026x')->assertRedirect(route('workspace.dashboard'));

        // The link works once.
        $this->post('/logout');
        $this->get('/set-password/'.$token.'?email='.urlencode($user->email))->assertSee('This link has expired');
    }

    public function test_a_new_admin_receives_exactly_the_five_default_grants(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/admin/admins', ['full_name' => 'Fixture Admin', 'email' => 'admin@example.test', 'send_welcome' => '0'])->assertRedirect();

        $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
        $this->assertTrue($admin->isAdmin());
        $this->assertSame('admin', $admin->role->slug);
        // The five view keys come with the Admin role (owner decision, 17 Dec 2026): nothing is granted per Admin.
        $this->assertSame(0, DB::table('admin_permission_grants')->where('user_id', $admin->id)->count());
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'admin.permission_granted')->where('subject_user_id', $admin->id)->count());
        $permissions = app(PermissionService::class);
        foreach (['admin.activity.view', 'admin.login_history.view', 'admin.users.view', 'admin.users.view_profile', 'admin.users.view_status'] as $key) {
            $this->assertTrue($permissions->allows($admin, $key), $key);
        }
        $this->assertFalse($permissions->allows($admin, 'admin.users.create'));
    }

    public function test_a_super_admin_cannot_be_created_through_the_application(): void
    {
        $super = $this->makeUser('super_admin');

        $this->actingAs($super)->post('/admin/users', ['full_name' => 'X', 'email' => 'x@example.test', 'user_type' => 'super_admin'])->assertRedirect();
        $this->assertSame(1, User::query()->where('user_type', 'super_admin')->count());
        $this->assertTrue(User::query()->where('email', 'x@example.test')->firstOrFail()->isRegularUser());
    }

    public function test_only_the_super_admin_creates_accounts(): void
    {
        $super = $this->makeUser('super_admin');
        $admin = $this->makeUser('admin');
        $this->grantDefaults($super, $admin);
        $regular = $this->makeUser();

        $this->actingAs($admin)->get('/admin/users/create')->assertForbidden();
        $this->actingAs($admin)->post('/admin/users', ['full_name' => 'X', 'email' => 'x1@example.test'])->assertForbidden();
        $this->actingAs($admin)->post('/admin/admins', ['full_name' => 'X', 'email' => 'x2@example.test'])->assertForbidden();
        $this->actingAs($regular)->post('/admin/users', ['full_name' => 'X', 'email' => 'x3@example.test'])->assertForbidden();
        $this->assertDatabaseMissing('users', ['email' => 'x1@example.test']);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $super = $this->makeUser('super_admin');
        $existing = $this->makeUser();

        $this->actingAs($super)->post('/admin/users', ['full_name' => 'Copy', 'email' => strtoupper($existing->email)])->assertSessionHasErrors('email');
    }

    private function grantDefaults(User $super, User $admin): void
    {
        foreach (DB::table('permissions')->where('admin_default', 1)->pluck('id') as $id) {
            DB::table('admin_permission_grants')->insert(['user_id' => $admin->id, 'permission_id' => $id, 'granted_by' => $super->id, 'granted_at' => now('UTC')]);
        }
    }
}
