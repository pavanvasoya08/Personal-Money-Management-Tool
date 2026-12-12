<?php

namespace App\Services\Security;

use App\Models\User;
use App\Support\UserTime;
use Carbon\CarbonImmutable;

final class SignInOutcome
{
    public const AUTHENTICATED = 'authenticated';

    public const CODE_REQUIRED = 'code_required';

    public const FAILED = 'failed';

    public const LOCKED = 'locked';

    public const INACTIVE = 'inactive';

    public const NOT_ACTIVATED = 'not_activated';

    private function __construct(public readonly string $status, public readonly ?User $user = null, public readonly ?CarbonImmutable $lockedUntil = null) {}

    public static function of(string $status, ?User $user = null, ?CarbonImmutable $lockedUntil = null): self
    {
        return new self($status, $user, $lockedUntil);
    }

    public function message(?string $timezone = null): string
    {
        return match ($this->status) {
            self::LOCKED => 'This account is temporarily locked after too many wrong passwords. Try again after '
                .$this->lockedUntil?->setTimezone($timezone ?? config('pmm.default_user_timezone'))->format(UserTime::TIME_FORMAT)
                .' or use "Forgot password".',
            self::INACTIVE => 'This account is inactive. Contact your administrator.',
            self::NOT_ACTIVATED => 'This account is not activated yet. Use the link in your welcome email, or "Forgot password" to get a new one.',
            default => 'The email or password is incorrect.',
        };
    }
}
