<?php

namespace Tests\Feature\Security;

use App\Services\Logging\LoginHistoryRecorder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\SignsIn;
use Tests\DatabaseTestCase;

class RetentionAndSecretsTest extends DatabaseTestCase
{
    use SignsIn;

    public function test_retention_removes_only_expired_records(): void
    {
        $user = $this->makeUser();
        $old = now('UTC')->subDays(40);
        $otp = fn ($created, $expires) => ['id' => (string) Str::ulid(), 'user_id' => $user->id, 'purpose' => 'sign_in', 'code_hash' => str_repeat('a', 64), 'expires_at' => $expires, 'created_at' => $created, 'updated_at' => $created];

        DB::table('email_otp_challenges')->insert([
            $otp($old, $old->copy()->addMinutes(10)),                 // expired 40 days ago → deleted
            $otp(now('UTC'), now('UTC')->addMinutes(10)),             // active → kept
        ]);
        DB::table('login_histories')->insert([
            ['id' => (string) Str::ulid(), 'user_id' => $user->id, 'event' => 'login_success', 'created_at' => now('UTC')->subYears(2)->subDay()],
            ['id' => (string) Str::ulid(), 'user_id' => $user->id, 'event' => 'login_success', 'created_at' => now('UTC')->subYear()],
        ]);
        DB::table('notification_dispatches')->insert(['id' => (string) Str::ulid(), 'user_id' => $user->id, 'notification_type' => 'sign_in_code', 'channel' => 'email', 'status' => 'sent', 'created_at' => now('UTC')->subYear()->subDay()]);

        $this->artisan('pmm:prune-security-records')->assertSuccessful();

        $this->assertSame(1, DB::table('email_otp_challenges')->where('user_id', $user->id)->count());
        $this->assertSame(1, DB::table('login_histories')->where('user_id', $user->id)->count());
        $this->assertSame(0, DB::table('notification_dispatches')->where('user_id', $user->id)->count());
    }

    public function test_history_tables_stay_append_only_outside_the_retention_job(): void
    {
        $user = $this->makeUser();
        app(LoginHistoryRecorder::class)->record('login_success', $user);

        $this->expectException(QueryException::class);
        DB::table('login_histories')->where('user_id', $user->id)->delete();
    }

    public function test_passwords_and_codes_never_reach_logs_or_history(): void
    {
        Notification::fake();
        $user = $this->makeUser('regular', ['two_factor_enabled_at' => now('UTC')]);
        $this->submitLogin($user->email, self::$fixturePassword);
        $code = $this->lastCodeFor($user);
        $this->post('/two-factor/email', ['code' => $code]);

        foreach (['login_histories', 'activity_logs', 'audit_logs', 'notification_dispatches', 'jobs', 'sessions'] as $table) {
            foreach (DB::table($table)->get() as $row) {
                $text = json_encode($row);
                $this->assertStringNotContainsString(self::$fixturePassword, $text, $table);
                $this->assertStringNotContainsString('"'.$code.'"', $text, $table);
            }
        }

        $log = storage_path('logs/laravel.log');
        if (is_file($log)) {
            $this->assertStringNotContainsString(self::$fixturePassword, (string) file_get_contents($log));
        }
    }

    public function test_the_approved_database_constraints_are_still_in_place(): void
    {
        $this->makeUser('super_admin');

        $this->expectException(QueryException::class);
        $this->makeUser('super_admin');
    }
}
