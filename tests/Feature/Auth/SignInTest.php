<?php

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SignsIn;
use Tests\DatabaseTestCase;

class SignInTest extends DatabaseTestCase
{
    use SignsIn;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_one_common_sign_in_page_lands_each_type_in_its_area(): void
    {
        $regular = $this->makeUser('regular');
        $this->submitLogin($regular->email, self::$fixturePassword)->assertRedirect(route('workspace.dashboard'));
        $this->assertAuthenticatedAs($regular);
        $this->post('/logout');

        $super = $this->makeUser('super_admin');
        $this->submitLogin($super->email, self::$fixturePassword)->assertRedirect(route('admin.dashboard'));
        $this->post('/logout');

        // Every Admin can view Administration through the Admin role (17 Dec 2026), so an Admin without grants lands there too.
        $adminWithoutGrants = $this->makeUser('admin');
        $this->submitLogin($adminWithoutGrants->email, self::$fixturePassword)->assertRedirect(route('admin.dashboard'));
    }

    public function test_successful_sign_in_regenerates_the_session_and_is_recorded(): void
    {
        $user = $this->makeUser();
        $this->get('/login');
        $before = session()->getId();

        $this->submitLogin($user->email, self::$fixturePassword);

        $this->assertNotSame($before, session()->getId());
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'login_success']);
        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertDatabaseHas('user_devices', ['user_id' => $user->id]);
    }

    public function test_unknown_email_and_wrong_password_get_the_same_generic_message(): void
    {
        $user = $this->makeUser();

        $this->submitLogin('nobody@example.test', 'whatever-123')->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);
        $this->submitLogin($user->email, 'wrong-password-1')->assertSessionHasErrors(['email' => 'The email or password is incorrect.']);

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', ['user_id' => null, 'event' => 'login_failed', 'email_attempted' => 'nobody@example.test']);
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'password_failed']);
        $this->assertSame(1, $user->refresh()->failed_login_count);
    }

    public function test_five_wrong_passwords_lock_the_account_for_fifteen_minutes(): void
    {
        $user = $this->makeUser();
        for ($i = 0; $i < 5; $i++) {
            $this->submitLogin($user->email, 'wrong-password-'.$i);
        }
        $this->clearLoginThrottle($user->email);

        $user->refresh();
        $this->assertTrue($user->isLocked());
        $this->assertEqualsWithDelta(15 * 60, now('UTC')->diffInSeconds($user->locked_until), 5);
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'locked']);

        // Even the correct password is refused while locked.
        $this->submitLogin($user->email, self::$fixturePassword)->assertSessionHasErrors('email');
        $this->assertGuest();

        // After the lock expires the correct password works again.
        $this->travel(16)->minutes();
        $this->clearLoginThrottle($user->email);
        $this->submitLogin($user->email, self::$fixturePassword)->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_inactive_and_not_activated_accounts_cannot_sign_in(): void
    {
        $inactive = $this->makeUser('regular', ['status' => 'inactive']);
        $this->submitLogin($inactive->email, self::$fixturePassword)->assertSessionHasErrors(['email' => 'This account is inactive. Contact your administrator.']);
        $this->assertGuest();

        $pending = $this->makeUser('regular', ['email_verified_at' => null]);
        $this->submitLogin($pending->email, self::$fixturePassword)->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_logout_ends_the_session_and_is_recorded(): void
    {
        $user = $this->makeUser();
        $this->submitLogin($user->email, self::$fixturePassword);

        $this->post('/logout')->assertRedirect();

        $this->assertGuest();
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'logout']);
        $this->get('/my/dashboard')->assertRedirect(route('login'));
    }

    public function test_remember_me_sets_a_remember_cookie(): void
    {
        $user = $this->makeUser();
        $response = $this->submitLogin($user->email, self::$fixturePassword, remember: true);

        $this->assertNotNull(collect($response->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_')));
        $this->assertNotNull($user->refresh()->remember_token);
    }

    public function test_a_deactivated_account_is_signed_out_on_its_next_request(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->get('/my/dashboard')->assertOk();

        DB::table('users')->where('id', $user->id)->update(['status' => 'inactive']);
        // A real request loads the account fresh from the database; the test's signed-in instance must too.
        $user->refresh();

        $this->get('/my/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_guests_cannot_reach_protected_pages(): void
    {
        foreach (['/my/dashboard', '/account/profile', '/account/security', '/admin', '/admin/users'] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }
}
