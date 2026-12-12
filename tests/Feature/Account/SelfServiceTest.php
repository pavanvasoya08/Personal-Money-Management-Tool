<?php

namespace Tests\Feature\Account;

use App\Notifications\Security\ConfirmMobileChange;
use App\Notifications\Security\ResetPasswordLink;
use App\Notifications\Security\VerifyNewEmail;
use App\Services\Logging\LoginHistoryRecorder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\SignsIn;
use Tests\DatabaseTestCase;

class SelfServiceTest extends DatabaseTestCase
{
    use SignsIn;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_account_pages_render_for_every_account_type(): void
    {
        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $user = $this->makeUser($type);
            foreach (['/account/profile', '/account/preferences', '/account/security', '/account/login-history', '/account/activity', '/my/dashboard'] as $url) {
                $this->actingAs($user)->get($url)->assertOk();
            }
        }
    }

    public function test_profile_edit_cannot_touch_administrator_controlled_fields(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->put('/account/profile', ['full_name' => 'New Name', 'city' => 'Pune', 'status' => 'inactive', 'user_type' => 'admin', 'role_id' => 'x', 'email' => 'hack@example.test'])->assertRedirect();

        $user->refresh();
        $this->assertSame('New Name', $user->full_name);
        $this->assertSame('Pune', $user->city);
        $this->assertSame('active', $user->status);
        $this->assertTrue($user->isRegularUser());
        $this->assertNotSame('hack@example.test', $user->email);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'event_type' => 'profile.updated']);
    }

    public function test_email_change_is_confirmed_through_the_new_address(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/account/profile/email', ['new_email' => 'new.address@example.test', 'current_password' => self::$fixturePassword])->assertRedirect();

        $this->assertNotSame('new.address@example.test', $user->refresh()->email);
        Notification::assertSentOnDemand(VerifyNewEmail::class, fn ($n, $c, $notifiable) => $notifiable->routes['mail'] === 'new.address@example.test');

        $row = DB::table('email_change_requests')->where('user_id', $user->id)->first();
        $this->assertSame(64, strlen($row->token_hash));

        $token = Str::random(64);
        DB::table('email_change_requests')->where('id', $row->id)->update(['token_hash' => hash('sha256', $token)]);
        $this->get('/contact-change/email/'.$row->id.'/'.$token)->assertOk()->assertSee('Confirm');
        $this->assertNotSame('new.address@example.test', $user->refresh()->email, 'Opening the link alone must not change anything.');

        $this->post('/contact-change/email/'.$row->id.'/'.$token)->assertOk()->assertSee('Email address confirmed');
        $this->assertSame('new.address@example.test', $user->refresh()->email);

        $this->post('/contact-change/email/'.$row->id.'/'.$token)->assertOk()->assertSee('Email not changed');
    }

    public function test_mobile_change_is_confirmed_through_the_registered_email(): void
    {
        $user = $this->makeUser('regular', ['mobile' => '+91 90000 00001']);
        $this->actingAs($user)->post('/account/profile/mobile', ['new_mobile' => '+91 90000 00009', 'current_password' => self::$fixturePassword])->assertRedirect();

        Notification::assertSentTo($user, ConfirmMobileChange::class);
        $this->assertSame('+91 90000 00001', $user->refresh()->mobile);

        $row = DB::table('mobile_change_requests')->where('user_id', $user->id)->first();
        $token = Str::random(64);
        DB::table('mobile_change_requests')->where('id', $row->id)->update(['token_hash' => hash('sha256', $token)]);
        $this->post('/contact-change/mobile/'.$row->id.'/'.$token)->assertOk();

        $this->assertSame('+91 90000 00009', $user->refresh()->mobile);
    }

    public function test_wrong_current_password_blocks_contact_changes(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/account/profile/email', ['new_email' => 'n@example.test', 'current_password' => 'nope'])->assertSessionHasErrorsIn('email', 'current_password');
        $this->assertDatabaseMissing('email_change_requests', ['user_id' => $user->id]);
    }

    public function test_password_change_signs_out_other_devices(): void
    {
        $user = $this->makeUser();
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        $this->actingAs($user)->put('/user/password', ['current_password' => self::$fixturePassword, 'password' => 'Brand-new-2027', 'password_confirmation' => 'Brand-new-2027'])->assertRedirect();

        $this->assertTrue(Hash::check('Brand-new-2027', $user->refresh()->password));
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'password_changed']);
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->put('/user/password', ['current_password' => self::$fixturePassword, 'password' => 'short1', 'password_confirmation' => 'short1'])->assertSessionHasErrorsIn('updatePassword', 'password');
        $this->actingAs($user)->put('/user/password', ['current_password' => self::$fixturePassword, 'password' => 'onlyletterslong', 'password_confirmation' => 'onlyletterslong'])->assertSessionHasErrorsIn('updatePassword', 'password');
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        $user = $this->makeUser();

        $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test']);
        $known = $this->post('/forgot-password', ['email' => $user->email]);

        $unknown->assertSessionHas('status');
        $known->assertSessionHas('status');
        $this->assertSame(session('status'), 'If an account exists for that email, a reset link is on its way. Check your inbox.');
        Notification::assertSentTo($user, ResetPasswordLink::class);
    }

    public function test_password_reset_clears_a_lock_and_signs_out_everywhere(): void
    {
        $user = $this->makeUser('regular', ['locked_until' => now('UTC')->addMinutes(10)]);
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $token = Password::broker('users')->createToken($user);

        $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Reset-pass-2027', 'password_confirmation' => 'Reset-pass-2027'])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertFalse($user->isLocked());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'password_reset']);
    }

    public function test_two_step_verification_can_be_turned_on_and_off(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->post('/account/security/two-factor')->assertRedirect();
        $this->actingAs($user)->post('/account/security/two-factor/confirm', ['code' => $this->lastCodeFor($user)])->assertRedirect();
        $this->assertNotNull($user->refresh()->two_factor_enabled_at);

        $this->actingAs($user)->delete('/account/security/two-factor', ['current_password' => 'wrong'])->assertSessionHasErrorsIn('twoFactorOff', 'current_password');
        $this->actingAs($user)->delete('/account/security/two-factor', ['current_password' => self::$fixturePassword])->assertRedirect();
        $this->assertNull($user->refresh()->two_factor_enabled_at);
    }

    public function test_profile_photos_are_private(): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('PHP GD extension is off: enable extension=gd in php.ini to run this test (it builds a test image).');
        }
        Storage::fake('local');
        $owner = $this->makeUser();
        $other = $this->makeUser();

        $this->actingAs($owner)->post('/account/profile/photo', ['photo' => UploadedFile::fake()->image('me.png', 200, 200)])->assertRedirect();
        $this->assertNotNull($owner->refresh()->profile_photo_path);

        $this->actingAs($owner)->get('/photos/'.$owner->reference)->assertOk();
        // The header avatar shows the new photo on every page.
        $this->actingAs($owner)->get('/my/dashboard')->assertOk()->assertSee('/photos/'.$owner->reference.'?v=', false);
        $this->actingAs($other)->get('/photos/'.$owner->reference)->assertNotFound();

        $this->actingAs($owner)->post('/account/profile/photo', ['photo' => UploadedFile::fake()->create('evil.php', 10, 'application/x-php')])->assertSessionHasErrors('photo');
    }

    public function test_own_login_history_shows_own_rows_only(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $recorder = app(LoginHistoryRecorder::class);
        $recorder->record('password_failed', $other);
        $recorder->record('login_success', $user);

        $response = $this->actingAs($user)->get('/account/login-history')->assertOk()->assertSee('Signed in');
        $response->assertDontSee('Wrong password');
    }
}
