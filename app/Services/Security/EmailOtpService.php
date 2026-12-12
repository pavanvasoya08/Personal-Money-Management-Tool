<?php

namespace App\Services\Security;

use App\Models\User;
use App\Notifications\Security\EmailOneTimeCode;
use App\Support\AppSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Email one-time codes (R-4, U-3, N-5, N-9; Schema "Email one-time codes").
 *
 * - 6 digits from random_int, valid 10 minutes; only an HMAC-SHA-256 hash is stored (email_otp_challenges).
 * - At most otp.resend_limit + 1 codes per user and purpose in any rolling otp.resend_window_minutes, counted
 *   from the table under a lock on the user's row: restarting the flow, a new tab or re-entering the
 *   password cannot reset it.
 * - Each new code invalidates the previous unused one (superseded).
 * - The fifth wrong entry invalidates the current code only; the account is never locked for that (N-5).
 * - The code is sent synchronously and never queued, so it is never written to the jobs table, and it is
 *   never logged.
 */
final class EmailOtpService
{
    public const PURPOSES = ['sign_in', 'two_factor_setup'];

    /**
     * Issue and email a new code.
     *
     * @throws OtpThrottled
     */
    public function issue(User $user, string $purpose): void
    {
        $this->assertPurpose($purpose);

        $code = DB::transaction(function () use ($user, $purpose): string {
            DB::table('users')->where('id', $user->getKey())->lockForUpdate()->first(['id']);

            $now = CarbonImmutable::now('UTC');
            $window = AppSettings::int('otp.resend_window_minutes');
            $allowed = AppSettings::int('otp.resend_limit') + 1;

            $recent = DB::table('email_otp_challenges')
                ->where('user_id', $user->getKey())
                ->where('purpose', $purpose)
                ->where('created_at', '>=', $now->subMinutes($window))
                ->orderBy('created_at')
                ->pluck('created_at');

            if ($recent->count() >= $allowed) {
                throw new OtpThrottled(CarbonImmutable::parse($recent->first(), 'UTC')->addMinutes($window));
            }

            DB::table('email_otp_challenges')
                ->where('user_id', $user->getKey())
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->update(['invalidated_at' => $now, 'invalidated_reason' => 'superseded', 'updated_at' => $now]);

            $length = AppSettings::int('otp.code_length');
            $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);

            DB::table('email_otp_challenges')->insert([
                'id' => (string) Str::ulid(),
                'user_id' => $user->getKey(),
                'purpose' => $purpose,
                'code_hash' => self::hash($code),
                'expires_at' => $now->addMinutes(AppSettings::int('otp.validity_minutes')),
                'attempts' => 0,
                'created_by' => $user->getKey(),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $code;
        });

        $user->notifyNow(new EmailOneTimeCode($code, $purpose, AppSettings::int('otp.validity_minutes')));
    }

    /** Check a submitted code against the newest usable code for this user and purpose. */
    public function verify(User $user, string $purpose, string $submitted): OtpResult
    {
        $this->assertPurpose($purpose);

        return DB::transaction(function () use ($user, $purpose, $submitted): OtpResult {
            $now = CarbonImmutable::now('UTC');
            $challenge = DB::table('email_otp_challenges')
                ->where('user_id', $user->getKey())
                ->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if ($challenge === null) {
                return OtpResult::Missing;
            }

            if (CarbonImmutable::parse($challenge->expires_at, 'UTC')->lessThanOrEqualTo($now)) {
                DB::table('email_otp_challenges')->where('id', $challenge->id)
                    ->update(['invalidated_at' => $now, 'invalidated_reason' => 'expired', 'updated_at' => $now]);

                return OtpResult::Expired;
            }

            $code = preg_replace('/\D/', '', $submitted) ?? '';
            if ($code !== '' && hash_equals($challenge->code_hash, self::hash($code))) {
                DB::table('email_otp_challenges')->where('id', $challenge->id)
                    ->update(['consumed_at' => $now, 'updated_at' => $now]);

                return OtpResult::Accepted;
            }

            $attempts = (int) $challenge->attempts + 1;
            $exhausted = $attempts >= AppSettings::int('otp.max_attempts');
            DB::table('email_otp_challenges')->where('id', $challenge->id)->update(array_filter([
                'attempts' => $attempts,
                'invalidated_at' => $exhausted ? $now : null,
                'invalidated_reason' => $exhausted ? 'max_attempts' : null,
                'updated_at' => $now,
            ], fn ($v) => $v !== null));

            return $exhausted ? OtpResult::Exhausted : OtpResult::Wrong;
        });
    }

    /** Wrong attempts left on the current code (for the screen), or null when there is no usable code. */
    public function attemptsLeft(User $user, string $purpose): ?int
    {
        $attempts = DB::table('email_otp_challenges')
            ->where('user_id', $user->getKey())->where('purpose', $purpose)
            ->whereNull('consumed_at')->whereNull('invalidated_at')
            ->where('expires_at', '>', now('UTC'))
            ->orderByDesc('created_at')->value('attempts');

        return $attempts === null ? null : max(0, AppSettings::int('otp.max_attempts') - (int) $attempts);
    }

    /** Resends still allowed in the rolling window (the first code is not a resend). */
    public function resendsLeft(User $user, string $purpose): int
    {
        $issued = DB::table('email_otp_challenges')
            ->where('user_id', $user->getKey())->where('purpose', $purpose)
            ->where('created_at', '>=', now('UTC')->subMinutes(AppSettings::int('otp.resend_window_minutes')))
            ->count();

        return max(0, AppSettings::int('otp.resend_limit') + 1 - max(1, $issued));
    }

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function assertPurpose(string $purpose): void
    {
        if (! in_array($purpose, self::PURPOSES, true)) {
            throw new \InvalidArgumentException("Unknown one-time code purpose {$purpose}.");
        }
    }
}
