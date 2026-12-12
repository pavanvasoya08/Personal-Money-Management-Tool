<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\Security\EmailOneTimeCode;
use App\Services\Security\EmailOtpService;
use App\Services\Security\OtpResult;
use App\Services\Security\OtpThrottled;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\SignsIn;
use Tests\DatabaseTestCase;

/** Email one-time codes: R-4, U-3, N-5, N-9 (6 digits, 10 minutes, 5 attempts, 1 + 3 codes per rolling 15 minutes). */
class EmailCodeTest extends DatabaseTestCase
{
    use SignsIn;

    private function twoFactorUser(): User
    {
        return $this->makeUser('regular', ['two_factor_enabled_at' => now('UTC')]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    public function test_password_alone_does_not_sign_in_a_two_step_account(): void
    {
        $user = $this->twoFactorUser();

        $this->submitLogin($user->email, self::$fixturePassword)->assertRedirect(route('two-factor.email'));

        $this->assertGuest();
        $this->get('/my/dashboard')->assertRedirect(route('login'));
        $this->get('/account/profile')->assertRedirect(route('login'));
        Notification::assertSentTo($user, EmailOneTimeCode::class);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $this->lastCodeFor($user));
    }

    public function test_the_correct_code_signs_in_and_cannot_be_reused(): void
    {
        $user = $this->twoFactorUser();
        $this->submitLogin($user->email, self::$fixturePassword);
        $code = $this->lastCodeFor($user);

        $this->post('/two-factor/email', ['code' => $code])->assertRedirect(route('workspace.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('login_histories', ['user_id' => $user->id, 'event' => 'login_success']);

        $this->post('/logout');
        $this->assertSame(OtpResult::Missing, app(EmailOtpService::class)->verify($user, 'sign_in', $code));
    }

    public function test_only_a_hash_of_the_code_is_stored(): void
    {
        $user = $this->twoFactorUser();
        $this->submitLogin($user->email, self::$fixturePassword);
        $code = $this->lastCodeFor($user);

        $row = DB::table('email_otp_challenges')->where('user_id', $user->id)->first();
        $this->assertSame(64, strlen($row->code_hash));
        $this->assertNotSame($code, $row->code_hash);
        $this->assertSame(EmailOtpService::hash($code), $row->code_hash);
    }

    public function test_five_wrong_codes_invalidate_the_code_without_locking_the_account(): void
    {
        $user = $this->twoFactorUser();
        $this->submitLogin($user->email, self::$fixturePassword);
        $code = $this->lastCodeFor($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor/email', ['code' => $wrong])->assertSessionHasErrors('code');
        }

        $this->post('/two-factor/email', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertDatabaseHas('email_otp_challenges', ['user_id' => $user->id, 'invalidated_reason' => 'max_attempts']);
        $this->assertSame(5, DB::table('login_histories')->where('user_id', $user->id)->where('event', 'two_factor_failed')->count());

        $user->refresh();
        $this->assertFalse($user->isLocked());
        $this->assertSame('active', $user->status);

        // A new code within the resend limit works.
        $this->post('/two-factor/email/resend')->assertSessionHasNoErrors();
        $this->post('/two-factor/email', ['code' => $this->lastCodeFor($user)])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_an_expired_code_is_refused(): void
    {
        $user = $this->twoFactorUser();
        $service = app(EmailOtpService::class);
        $service->issue($user, 'sign_in');
        $code = $this->lastCodeFor($user);

        $this->travel(10)->minutes();
        $this->travel(1)->seconds();

        $this->assertSame(OtpResult::Expired, $service->verify($user, 'sign_in', $code));
    }

    public function test_a_new_code_invalidates_the_previous_one(): void
    {
        $user = $this->twoFactorUser();
        $service = app(EmailOtpService::class);
        $service->issue($user, 'sign_in');
        $first = $this->lastCodeFor($user);
        $service->issue($user, 'sign_in');
        $second = $this->lastCodeFor($user);

        if ($first !== $second) {
            $this->assertSame(OtpResult::Wrong, $service->verify($user, 'sign_in', $first));
        }
        $this->assertSame(OtpResult::Accepted, $service->verify($user, 'sign_in', $second));
        $this->assertDatabaseHas('email_otp_challenges', ['user_id' => $user->id, 'invalidated_reason' => 'superseded']);
    }

    public function test_one_initial_code_plus_three_resends_per_rolling_window(): void
    {
        $user = $this->twoFactorUser();
        $service = app(EmailOtpService::class);

        for ($i = 0; $i < 4; $i++) {
            $service->issue($user, 'sign_in');
            $this->travel(1)->minutes();
        }

        try {
            $service->issue($user, 'sign_in');
            $this->fail('A fifth code inside 15 minutes was issued.');
        } catch (OtpThrottled $e) {
            $this->assertTrue($e->availableAt->isFuture());
        }

        // Rolling window: once the first code is older than 15 minutes, one more is allowed.
        $this->travel(12)->minutes();
        $service->issue($user, 'sign_in');
        $this->assertSame(5, DB::table('email_otp_challenges')->where('user_id', $user->id)->count());
    }

    public function test_restarting_the_sign_in_cannot_reset_the_limit(): void
    {
        $user = $this->twoFactorUser();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/two-factor/email/cancel');
            $this->clearLoginThrottle($user->email);
            $this->submitLogin($user->email, self::$fixturePassword)->assertRedirect(route('two-factor.email'));
        }
        $this->post('/two-factor/email/cancel');
        $this->clearLoginThrottle($user->email);
        $this->submitLogin($user->email, self::$fixturePassword);

        $this->assertSame(4, DB::table('email_otp_challenges')->where('user_id', $user->id)->count());
        $this->post('/two-factor/email/resend')->assertSessionHasErrors('code');
        $this->assertSame(4, DB::table('email_otp_challenges')->where('user_id', $user->id)->count());
    }

    public function test_the_code_screen_needs_a_pending_sign_in(): void
    {
        $this->get('/two-factor/email')->assertRedirect(route('login'));
        $this->post('/two-factor/email', ['code' => '123456'])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_after_a_two_step_reset_the_user_sets_it_up_again_at_sign_in(): void
    {
        $user = $this->makeUser('regular', ['two_factor_reset_required' => true]);
        $this->submitLogin($user->email, self::$fixturePassword)->assertRedirect(route('two-factor.email'));
        $this->get('/two-factor/email')->assertOk()->assertSee('Set up two-step verification');

        $this->post('/two-factor/email', ['code' => $this->lastCodeFor($user)])->assertRedirect();

        $user->refresh();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->two_factor_enabled_at);
        $this->assertFalse($user->two_factor_reset_required);
    }
}
