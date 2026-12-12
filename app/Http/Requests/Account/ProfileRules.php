<?php

namespace App\Http\Requests\Account;

use Illuminate\Validation\Rule;

/** Shared validation for the common profile details (I-7), lengths from the Schema Document (users). */
final class ProfileRules
{
    public const GENDERS = ['female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'prefer_not_to_say' => 'Prefer not to say'];

    /** @return array<string, mixed> */
    public static function details(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'date_of_birth' => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['nullable', Rule::in(array_keys(self::GENDERS))],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return list<mixed> */
    public static function mobile(): array
    {
        return ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9][0-9 ()\-]{6,19}$/'];
    }
}
