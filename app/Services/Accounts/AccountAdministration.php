<?php

namespace App\Services\Accounts;

use App\Jobs\DeleteUserAccount;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Account\SecurityNotice;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\AuditLogger;
use App\Services\Security\SessionRevoker;
use App\Support\Mask;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Administrative actions on another account. Authorization (who may act on whom, with which key) is decided
 * by App\Policies\UserAccountPolicy before these methods run; each method re-checks the invariants that must
 * hold whatever the caller (never the Super Admin account, never one's own account, never a financial field).
 * Every change is audited with field names only — never values, passwords, codes or tokens (I-7, U-10).
 */
final class AccountAdministration
{
    /** Common profile details (I-7). Never financial fields. */
    public const PROFILE_FIELDS = ['full_name', 'email', 'mobile', 'date_of_birth', 'gender', 'address_line', 'city', 'state', 'country'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ActivityLogger $activity,
        private readonly SessionRevoker $sessions,
        private readonly AccountProvisioner $provisioner,
    ) {}

    /**
     * Administrator edit of a User's profile details: the Super Admin, or an Admin granted admin.users.edit
     * (owner decision, 12 Dec 2026, amending I-7). Admin accounts are edited by the Super Admin only. Email and mobile are
     * saved directly with no code, verification or approval (U-10); informational notices follow (N-3).
     *
     * @param  array<string, mixed>  $input
     * @return list<string> changed field names
     */
    public function updateProfile(User $actor, User $target, array $input): array
    {
        $this->guardTarget($actor, $target);

        $input = array_intersect_key($input, array_flip(self::PROFILE_FIELDS));
        if (isset($input['email'])) {
            $input['email'] = Str::lower(trim((string) $input['email']));
        }

        $previousEmail = $target->email;
        $changed = [];

        DB::transaction(function () use ($actor, $target, $input, &$changed): void {
            $target->forceFill($input);
            $changed = array_keys($target->getDirty());
            if ($changed === []) {
                return;
            }

            $now = now('UTC');
            if (in_array('email', $changed, true)) {
                $target->email_verified_at = $now;
                DB::table('email_change_requests')->where('user_id', $target->getKey())->whereNull('verified_at')->whereNull('cancelled_at')->update(['cancelled_at' => $now, 'updated_at' => $now]);
            }
            if (in_array('mobile', $changed, true)) {
                $target->mobile_verified_at = $target->mobile !== null ? $now : null;
                DB::table('mobile_change_requests')->where('user_id', $target->getKey())->whereNull('verified_at')->whereNull('cancelled_at')->update(['cancelled_at' => $now, 'updated_at' => $now]);
            }
            $target->save();

            foreach (array_intersect($changed, ['email', 'mobile']) as $field) {
                $this->audit->log($actor->isSuperAdmin() ? "user.{$field}_changed_by_super_admin" : "user.{$field}_changed_by_admin", $actor, $target, 'users', ['field' => $field, 'verification' => 'none']);
            }
            $others = array_values(array_diff($changed, ['email', 'mobile']));
            if ($others !== []) {
                $this->audit->log('user.profile_updated', $actor, $target, 'users', ['fields' => $others]);
            }
            $this->activity->log($target, 'profile.updated_by_administrator', 'profile', ($actor->isSuperAdmin() ? 'Profile details changed by the Super Admin' : 'Profile details changed by an Admin'), $actor, adminVisible: true, changes: ['fields' => $changed]);
        });

        $when = UserTime::formatDateTime(now('UTC'), $target->settings?->timezone ?? config('pmm.default_user_timezone'));
        if (in_array('email', $changed, true)) {
            $masked = Mask::email($target->email);
            Notification::route('mail', $previousEmail)->notify(new SecurityNotice('contact_email_changed', $masked, $when, 'previous_address', $target->getKey()));
            $target->notify(new SecurityNotice('contact_email_changed', $masked, $when, 'new_address'));
        }
        if (in_array('mobile', $changed, true)) {
            $target->notify(new SecurityNotice('contact_mobile_changed', Mask::mobile($target->mobile), $when, 'registered_address'));
        }

        return $changed;
    }

    /** Deactivate (blocks sign-in, ends sessions, keeps all data) or reactivate. */
    public function setStatus(User $actor, User $target, string $status): void
    {
        $this->guardTarget($actor, $target);
        if (! in_array($status, ['active', 'inactive'], true) || $target->status === $status) {
            return;
        }

        DB::transaction(function () use ($actor, $target, $status): void {
            $target->forceFill(['status' => $status])->save();
            if ($status === 'inactive') {
                $this->sessions->revoke($target);
            }
            $this->audit->log('user.status_changed', $actor, $target, 'users', ['status' => $status]);
            $this->activity->log($target, $status === 'inactive' ? 'account.deactivated' : 'account.reactivated', 'account', $status === 'inactive' ? 'Account deactivated' : 'Account reactivated', $actor, adminVisible: true);
        });

        $target->notify(new SecurityNotice($status === 'inactive' ? 'account_deactivated' : 'account_reactivated'));
    }

    public function unlock(User $actor, User $target): void
    {
        $this->guardTarget($actor, $target);

        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['locked_until' => null, 'failed_login_count' => 0])->save();
            $this->audit->log('user.unlocked', $actor, $target, 'users');
            $this->activity->log($target, 'account.unlocked', 'security', 'Account unlocked by an administrator', $actor, adminVisible: true);
        });
    }

    /** Standard reset email to the user's own address; never shown to the administrator. */
    public function sendPasswordReset(User $actor, User $target): void
    {
        $this->guardTarget($actor, $target);

        if ($target->email_verified_at === null) {
            // Never activated: send the welcome (set-password) link again instead.
            $this->provisioner->sendWelcome($target);
        } else {
            Password::broker('users')->sendResetLink(['email' => $target->email]);
        }

        $this->audit->log('user.password_reset_link_sent', $actor, $target, 'users');
    }

    public function revokeSessions(User $actor, User $target): void
    {
        $this->guardTarget($actor, $target);

        DB::transaction(function () use ($actor, $target): void {
            $this->sessions->revoke($target);
            $this->audit->log('user.sessions_revoked', $actor, $target, 'users');
            $this->activity->log($target, 'security.sessions_revoked', 'security', 'Signed out of all devices by an administrator', $actor, adminVisible: true);
        });

        $target->notify(new SecurityNotice('sessions_revoked'));
    }

    /** D-06: Super Admin password re-entry, sessions revoked, user emailed, audited, set up again at next sign-in. */
    public function resetTwoFactor(User $actor, User $target, string $actorPassword): void
    {
        $this->guardTarget($actor, $target);
        if (! $actor->isSuperAdmin()) {
            throw new LogicException('Two-step verification resets are reserved to the Super Admin (D-06).');
        }
        if (! Hash::check($actorPassword, $actor->password)) {
            throw ValidationException::withMessages(['password' => 'Your password is not correct.']);
        }

        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['two_factor_enabled_at' => null, 'two_factor_reset_required' => true])->save();
            $this->sessions->revoke($target);
            DB::table('email_otp_challenges')->where('user_id', $target->getKey())->whereNull('consumed_at')->whereNull('invalidated_at')
                ->update(['invalidated_at' => now('UTC'), 'invalidated_reason' => 'superseded', 'updated_at' => now('UTC')]);
            $this->audit->log('user.two_factor_reset', $actor, $target, 'users');
            $this->activity->log($target, 'security.two_factor_reset', 'security', 'Two-step verification reset by the Super Admin', $actor, adminVisible: true);
        });

        $target->notify(new SecurityNotice('two_factor_reset'));
    }

    /** Only roles of the user's own type (Regular User custom or system role); never super-admin or admin. */
    public function assignRole(User $actor, User $target, Role $role): void
    {
        $this->guardTarget($actor, $target);
        // A User gets a User role; an Admin gets an Admin role (only the Super Admin acts on Admins: guardTarget).
        $expected = $target->isAdmin() ? 'admin' : ($target->isRegularUser() ? 'regular' : null);
        if ($expected === null || $role->user_type?->value !== $expected) {
            throw ValidationException::withMessages(['role_id' => $target->isAdmin() ? 'Choose a role for Admins.' : 'Choose a user role.']);
        }
        if ($target->role_id === $role->getKey()) {
            return;
        }

        DB::transaction(function () use ($actor, $target, $role): void {
            $target->forceFill(['role_id' => $role->getKey()])->save();
            $this->audit->log('user.role_assigned', $actor, $target, $target->isAdmin() ? 'admins' : 'users', ['role' => $role->slug]);
            $this->activity->log($target, 'account.role_changed', 'account', 'Role changed by an administrator', $actor, adminVisible: true);
        });
    }

    /** Typed-email confirmation, then a background job (nobody sees the data removed). */
    public function requestDeletion(User $actor, User $target, string $typedEmail): void
    {
        $this->guardTarget($actor, $target);
        if (! hash_equals(Str::lower($target->email), Str::lower(trim($typedEmail)))) {
            throw ValidationException::withMessages(['confirmation' => 'Type the account\'s email address exactly to confirm.']);
        }

        DB::transaction(function () use ($actor, $target): void {
            $target->forceFill(['status' => 'inactive'])->save();
            $this->sessions->revoke($target);
            $this->audit->log('user.deletion_requested', $actor, $target, 'users', ['user_type' => $target->user_type->value], 'user', $target->reference);
        });

        DeleteUserAccount::dispatch($target->getKey(), $actor->getKey())->afterCommit();
    }

    /** Invariants that hold for every administrative action, whatever the permission check said. */
    private function guardTarget(User $actor, User $target): void
    {
        if ($target->isSuperAdmin()) {
            throw new LogicException('The Super Admin account cannot be changed through the administration area (U-8, N-1).');
        }
        if ($actor->is($target)) {
            throw new LogicException('Use My Profile and Password and security for your own account.');
        }
        if (! $actor->isSuperAdmin() && ! $target->isRegularUser()) {
            throw new LogicException('Granted user-management permissions act on User accounts only (N-1).');
        }
    }
}
