<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Account\ProfileRules;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Super Admin create / edit of a Regular User or Admin account: common profile details only (I-7). No
 * password, user type, financial or permission field can be submitted; the user type comes from the route.
 */
class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null) {
            return false;
        }
        if ($actor->isSuperAdmin()) {
            return true;
        }

        // An Admin may create or edit Users when granted (admin.users.create / admin.users.edit); the route
        // middleware and UserAccountPolicy check the same keys. Admin accounts stay Super Admin only.
        $reference = $this->route('account');
        $editing = is_string($reference) && User::query()->where('reference', $reference)->exists();

        return $this->route('type') === 'regular'
            && $actor->can($editing ? 'admin.users.edit' : 'admin.users.create');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $reference = $this->route('account');
        $target = is_string($reference) ? User::query()->where('reference', $reference)->first() : null;
        $creating = $target === null;
        $type = $this->route('type');

        return [
            ...ProfileRules::details(),
            'email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')->ignore($target?->getKey())],
            'mobile' => ProfileRules::mobile(),
            // Chosen at creation, and changeable on the edit form (checked again by assignRole): a User role for
            // Users, an Admin role (system or custom, 17 Dec 2026) for Admins.
            'role_id' => ['nullable', Rule::exists('roles', 'id')->where('user_type', $type === 'admin' ? 'admin' : 'regular')],
            'status' => $creating ? ['nullable', Rule::in(['active', 'inactive'])] : ['prohibited'],
            'send_welcome' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
        }
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'That email address is already used by another account.',
            'mobile.regex' => 'Enter a valid mobile number, for example +91 98200 12345.',
        ];
    }
}
