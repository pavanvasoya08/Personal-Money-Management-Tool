<?php

namespace App\Models;

use App\Enums\UserType;
use App\Exceptions\OwnershipViolation;
use App\Models\Concerns\BelongsToOwner;
use App\Notifications\Security\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use LogicException;

/**
 * Table 10: users — one row per person who can sign in: the single Super Admin, an Admin or a Regular User
 * (U-8). Every account owns a private financial workspace (A1-03, N-2).
 *
 * user_type, role, status, email and mobile are changed only by the account services of later phases, never
 * by mass assignment. There is no public registration.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUlids, Notifiable;

    protected $table = 'users';

    /** Common profile details the user edits in My Profile (I-7). */
    protected $fillable = [
        'full_name',
        'profile_photo_path',
        'date_of_birth',
        'gender',
        'address_line',
        'city',
        'state',
        'country',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'user_type' => UserType::class,
            'email_verified_at' => 'datetime',
            'mobile_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_enabled_at' => 'datetime',
            'two_factor_reset_required' => 'boolean',
            'date_of_birth' => 'date',
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // The user type is fixed when the account is created (U-8): no promotion, no demotion.
        static::updating(function (User $user): void {
            if ($user->isDirty('user_type')) {
                throw new LogicException('A user type can never be changed after the account is created.');
            }
        });
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /** @return HasOne<UserSetting, $this> */
    public function settings(): HasOne
    {
        return $this->hasOne(UserSetting::class, 'user_id');
    }

    /** Administrative permissions the Super Admin granted to this Admin (N-1). Never financial access. */
    public function administrativeGrants(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'admin_permission_grants', 'user_id', 'permission_id')
            ->withPivot(['granted_by', 'granted_at']);
    }

    /** @return HasMany<UserDevice, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(UserDevice::class, 'user_id');
    }

    /** Forgot-password and administrator-sent reset links use PMM's email (sent synchronously, dispatch recorded). */
    public function sendPasswordResetNotification($token): void
    {
        $this->notifyNow(new ResetPasswordLink($token));
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /** An account created by the Super Admin is activated when its owner sets a password from the welcome link. */
    public function isActivated(): bool
    {
        return $this->email_verified_at !== null;
    }

    public function usesTwoFactor(): bool
    {
        return $this->two_factor_enabled_at !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->user_type === UserType::SuperAdmin;
    }

    public function isAdmin(): bool
    {
        return $this->user_type === UserType::Admin;
    }

    public function isRegularUser(): bool
    {
        return $this->user_type === UserType::Regular;
    }

    /**
     * Start a query on one of this user's own financial records, e.g. $user->owned(Account::class).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<TModel>  $model
     * @return Builder<TModel>
     */
    public function owned(string $model): Builder
    {
        if (! in_array(BelongsToOwner::class, class_uses_recursive($model), true)) {
            throw OwnershipViolation::notOwnerScoped($model);
        }

        return $model::query()->ownedBy($this);
    }
}
