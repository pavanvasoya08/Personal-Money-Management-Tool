<?php

namespace App\Services\Accounts;

use App\Enums\UserType;
use App\Models\Role;
use App\Models\User;
use App\Notifications\Security\SetPasswordLink;
use App\Services\Authorization\PermissionService;
use App\Services\Finance\SystemCategories;
use App\Services\Logging\ActivityLogger;
use App\Services\Logging\AuditLogger;
use App\Support\AppSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use LogicException;

/**
 * The only way accounts are created (U-8, A1-04, N-8; Schema "One Super Admin").
 *
 * - createSuperAdmin(): installation command only; refuses when a Super Admin exists (the database also
 *   rejects a second through the unique super_admin_marker).
 * - create(): the Super Admin creating an Admin or a Regular User. super_admin is never accepted.
 *
 * Every account gets an unusable random password (nobody ever sets or sees it), approved default settings,
 * an audit entry and a welcome email with a single-use set-password link. A new Admin receives the five
 * default administrative grants (N-8), written once in the same transaction and audited with source default.
 */
final class AccountProvisioner
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ActivityLogger $activity,
        private readonly SystemCategories $systemCategories,
    ) {}

    /**
     * @param  array{full_name: string, email: string, mobile?: ?string}  $details
     */
    public function createSuperAdmin(array $details): User
    {
        if (User::query()->where('user_type', UserType::SuperAdmin->value)->exists()) {
            throw new LogicException('A Super Admin already exists. Exactly one Super Admin is allowed (U-8).');
        }

        $user = DB::transaction(function () use ($details): User {
            $user = $this->insert(UserType::SuperAdmin, Role::query()->where('slug', 'super-admin')->firstOrFail(), $details, null);
            $this->audit->log('user.created', null, $user, 'users', ['user_type' => 'super_admin', 'source' => 'installation_command']);

            return $user;
        });

        $this->sendWelcome($user);

        return $user;
    }

    /**
     * @param  array{full_name: string, email: string, mobile?: ?string, role_id?: ?string, status?: ?string, date_of_birth?: ?string, gender?: ?string, address_line?: ?string, city?: ?string, state?: ?string, country?: ?string}  $details
     */
    public function create(User $actor, UserType $type, array $details, bool $sendWelcome = true): User
    {
        // The Super Admin creates Users and Admins; an Admin may create Users when granted admin.users.create
        // (owner decision, 12 Dec 2026, amending A1-04). Admin accounts stay Super Admin only (U-8).
        $mayCreate = $actor->isSuperAdmin()
            || ($type === UserType::Regular && $actor->isAdmin() && app(PermissionService::class)->allows($actor, 'admin.users.create'));
        if (! $mayCreate) {
            throw new LogicException('This account may not create accounts of that type (A1-04, U-8).');
        }
        if ($type === UserType::SuperAdmin) {
            throw new LogicException('A Super Admin cannot be created through the application (U-8).');
        }

        $role = $type === UserType::Admin
            ? Role::query()->where('slug', 'admin')->firstOrFail()
            : Role::query()->where('user_type', 'regular')->findOrFail($details['role_id'] ?? Role::query()->where('slug', 'regular-user')->value('id'));

        $user = DB::transaction(function () use ($actor, $type, $role, $details): User {
            $user = $this->insert($type, $role, $details, $actor);

            $this->audit->log('user.created', $actor, $user, 'users', ['user_type' => $type->value, 'role' => $role->slug]);
            $this->activity->log($user, 'account.created', 'account', $actor->isSuperAdmin() ? 'Account created by the Super Admin' : 'Account created by an Admin', $actor, adminVisible: true, safeReference: $user->reference);

            if ($type === UserType::Admin) {
                $now = now('UTC');
                foreach (DB::table('permissions')->where('scope', 'admin')->where('admin_default', 1)->where('admin_grantable', 1)->orderBy('key')->get(['id', 'key']) as $permission) {
                    DB::table('admin_permission_grants')->insert(['user_id' => $user->getKey(), 'permission_id' => $permission->id, 'granted_by' => $actor->getKey(), 'granted_at' => $now]);
                    $this->audit->log('admin.permission_granted', $actor, $user, 'admins', ['permission_key' => $permission->key, 'source' => 'default']);
                }
            }

            return $user;
        });

        if ($sendWelcome) {
            $this->sendWelcome($user);
        }

        return $user;
    }

    /** Send (or send again) the single-use set-password link. Returns false if the email could not be sent. */
    public function sendWelcome(User $user): bool
    {
        $broker = Password::broker('invitations');
        $token = $broker->createToken($user);

        try {
            $user->notifyNow(new SetPasswordLink($token, intdiv((int) config('auth.passwords.invitations.expire'), 60)));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @param  array<string, mixed>  $details */
    private function insert(UserType $type, Role $role, array $details, ?User $actor): User
    {
        if ($role->user_type !== $type) {
            throw new LogicException('The role must match the user type.');
        }

        $user = new User;
        $user->forceFill([
            'user_type' => $type->value,
            'role_id' => $role->getKey(),
            'full_name' => trim($details['full_name']),
            'email' => Str::lower(trim($details['email'])),
            'mobile' => $details['mobile'] ?? null,
            'date_of_birth' => $details['date_of_birth'] ?? null,
            'gender' => $details['gender'] ?? null,
            'address_line' => $details['address_line'] ?? null,
            'city' => $details['city'] ?? null,
            'state' => $details['state'] ?? null,
            'country' => $details['country'] ?? null,
            'status' => $type === UserType::SuperAdmin ? 'active' : (($details['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active'),
            // Unusable until the user sets a password from the welcome link (Schema, users.password).
            'password' => Hash::make(Str::random(64)),
            'created_by' => $actor?->getKey(),
        ])->save();

        $now = now('UTC');
        DB::table('user_settings')->insert([
            'user_id' => $user->getKey(),
            'timezone' => AppSettings::string('default_timezone') ?: config('pmm.default_user_timezone'),
            'language' => 'en',
            'date_format' => config('pmm.date_format'),
            'fy_start_month' => AppSettings::int('financial_year.default_start_month') ?: 4,
            'email_budget_alerts' => 1,
            'email_goal_achieved' => 1,
            'created_by' => $actor?->getKey() ?? $user->getKey(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // The five system categories the calculation rules post to (Schema, categories).
        $this->systemCategories->ensureFor($user);

        return $user->refresh();
    }
}
