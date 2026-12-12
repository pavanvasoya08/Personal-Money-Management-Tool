<?php

namespace App\Services\Accounts;

use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Notifications\Security\ConfirmMobileChange;
use App\Notifications\Security\VerifyNewEmail;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\AuditLogger;
use App\Support\Mask;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Self-service email and mobile changes (D-01): a new email is confirmed through the NEW address; a new
 * mobile number through the registered email. No Super Admin approval. Only a SHA-256 hash of the link token
 * is stored; pending requests are deleted 30 days after completion, cancellation or expiry (N-7).
 */
final class ContactChangeService
{
    public function __construct(private readonly ActivityLogger $activity, private readonly AuditLogger $audit) {}

    public function requestEmailChange(User $user, string $newEmail): void
    {
        $newEmail = Str::lower(trim($newEmail));
        $token = Str::random(64);
        $hours = (int) config('pmm.auth.contact_change_hours', 24);

        $id = DB::transaction(function () use ($user, $newEmail, $token, $hours): string {
            $now = now('UTC');
            DB::table('email_change_requests')->where('user_id', $user->getKey())->whereNull('verified_at')->whereNull('cancelled_at')
                ->update(['cancelled_at' => $now, 'updated_at' => $now]);
            $id = (string) Str::ulid();
            DB::table('email_change_requests')->insert([
                'id' => $id, 'user_id' => $user->getKey(), 'new_email' => $newEmail, 'token_hash' => hash('sha256', $token),
                'requested_by' => $user->getKey(), 'expires_at' => $now->copy()->addHours($hours),
                'created_by' => $user->getKey(), 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->activity->log($user, 'profile.email_change_requested', 'profile', 'Email change requested; waiting for confirmation from the new address', $user);

            return $id;
        });

        Notification::route('mail', $newEmail)->notifyNow(new VerifyNewEmail(route('settings.email.confirm', ['request' => $id, 'token' => $token]), $hours, $user->getKey()));
    }

    /** @return User the updated account */
    public function confirmEmailChange(string $requestId, string $token): User
    {
        return DB::transaction(function () use ($requestId, $token): User {
            $row = $this->openRequest('email_change_requests', $requestId, $token);
            $user = User::query()->lockForUpdate()->findOrFail($row->user_id);

            if (User::query()->where('email', $row->new_email)->whereKeyNot($user->getKey())->exists()) {
                throw ValidationException::withMessages(['email' => 'That email address is already used by another account.']);
            }

            $previous = $user->email;
            $now = now('UTC');
            $user->forceFill(['email' => $row->new_email, 'email_verified_at' => $now])->save();
            DB::table('email_change_requests')->where('id', $row->id)->update(['verified_at' => $now, 'updated_at' => $now]);
            DB::table('password_reset_tokens')->where('email', $previous)->delete();

            $this->activity->log($user, 'profile.email_changed', 'profile', 'Sign-in email changed after confirmation from the new address', $user, adminVisible: true);
            $this->audit->log('user.email_changed', $user, $user, 'profile', ['field' => 'email', 'verification' => 'new_address']);

            Notification::route('mail', $previous)->notify(new SecurityNotice('email_changed', Mask::email($user->email), null, 'previous_address', $user->getKey()));

            return $user;
        });
    }

    public function requestMobileChange(User $user, string $newMobile): void
    {
        $token = Str::random(64);
        $hours = (int) config('pmm.auth.contact_change_hours', 24);

        $id = DB::transaction(function () use ($user, $newMobile, $token, $hours): string {
            $now = now('UTC');
            DB::table('mobile_change_requests')->where('user_id', $user->getKey())->whereNull('verified_at')->whereNull('cancelled_at')
                ->update(['cancelled_at' => $now, 'updated_at' => $now]);
            $id = (string) Str::ulid();
            DB::table('mobile_change_requests')->insert([
                'id' => $id, 'user_id' => $user->getKey(), 'new_mobile' => trim($newMobile), 'token_hash' => hash('sha256', $token),
                'requested_by' => $user->getKey(), 'expires_at' => $now->copy()->addHours($hours),
                'created_by' => $user->getKey(), 'created_at' => $now, 'updated_at' => $now,
            ]);
            $this->activity->log($user, 'profile.mobile_change_requested', 'profile', 'Mobile number change requested; waiting for confirmation from the registered email', $user);

            return $id;
        });

        $user->notifyNow(new ConfirmMobileChange(route('settings.mobile.confirm', ['request' => $id, 'token' => $token]), Mask::mobile($newMobile), $hours));
    }

    public function confirmMobileChange(string $requestId, string $token): User
    {
        return DB::transaction(function () use ($requestId, $token): User {
            $row = $this->openRequest('mobile_change_requests', $requestId, $token);
            $user = User::query()->lockForUpdate()->findOrFail($row->user_id);
            $now = now('UTC');
            $user->forceFill(['mobile' => $row->new_mobile, 'mobile_verified_at' => $now])->save();
            DB::table('mobile_change_requests')->where('id', $row->id)->update(['verified_at' => $now, 'updated_at' => $now]);

            $this->activity->log($user, 'profile.mobile_changed', 'profile', 'Mobile number changed after confirmation from the registered email', $user, adminVisible: true);
            $this->audit->log('user.mobile_changed', $user, $user, 'profile', ['field' => 'mobile', 'verification' => 'registered_email']);
            $user->notify(new SecurityNotice('mobile_changed', Mask::mobile($user->mobile)));

            return $user;
        });
    }

    /** @return object{id: string, user_id: string, new_email?: string, new_mobile?: string} */
    private function openRequest(string $table, string $id, string $token): object
    {
        $row = DB::table($table)->where('id', $id)->lockForUpdate()->first();

        if ($row === null || $row->verified_at !== null || $row->cancelled_at !== null || ! hash_equals($row->token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages(['link' => 'This confirmation link is not valid. It may have been used or replaced by a newer request.']);
        }
        if (now('UTC')->greaterThanOrEqualTo($row->expires_at)) {
            throw ValidationException::withMessages(['link' => 'This confirmation link has expired. Request the change again.']);
        }

        return $row;
    }
}
