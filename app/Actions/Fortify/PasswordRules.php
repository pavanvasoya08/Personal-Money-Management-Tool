<?php

namespace App\Actions\Fortify;

use Illuminate\Validation\Rules\Password;

/** New-password rules: at least password.min_length characters (10), with letters and numbers (Phase 2 design). */
trait PasswordRules
{
    /** @return array<int, mixed> */
    protected function passwordRules(): array
    {
        return ['required', 'string', 'max:255', Password::default(), 'confirmed'];
    }
}
