<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Test-only factory with fictional data. Requires the reference seeders (roles). user_type, role_id and the
 * password are written with forceFill-style factory attributes; there is no default production password.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'role_id' => fn () => Role::query()->where('slug', 'regular-user')->value('id'),
            'user_type' => 'regular',
            'full_name' => 'Fixture '.Str::title(Str::random(6)),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => Str::password(32),
            'status' => 'active',
        ];
    }

    public function admin(): static
    {
        return $this->state(fn () => [
            'role_id' => Role::query()->where('slug', 'admin')->value('id'),
            'user_type' => 'admin',
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn () => [
            'role_id' => Role::query()->where('slug', 'super-admin')->value('id'),
            'user_type' => 'super_admin',
        ]);
    }
}
