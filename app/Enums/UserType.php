<?php

namespace App\Enums;

/** The three account types (U-8). Exactly one super_admin exists; the type never changes after creation. */
enum UserType: string
{
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Regular = 'regular';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Admin => 'Admin',
            self::Regular => 'Regular User',
        };
    }

    /** Super Admin and Admin can enter the administration workspace (within their permissions). */
    public function hasAdministrationWorkspace(): bool
    {
        return $this !== self::Regular;
    }
}
