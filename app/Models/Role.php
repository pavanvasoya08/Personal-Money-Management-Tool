<?php

namespace App\Models;

use App\Enums\UserType;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table 7: roles — system roles super-admin, admin, regular-user; custom roles of type regular (I-1, U-8),
 * and custom roles of type admin, managed by the Super Admin only (owner decision, 17 Dec 2026).
 *
 * Deletion: configuration/content (class E).
 */
class Role extends Model
{
    use HasUlids;

    protected $table = 'roles';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = [
        'name',
        'slug',
        'user_type',
        'is_system',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'user_type' => UserType::class,
            'is_system' => 'boolean',
        ];
    }

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'role_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withTimestamps();
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role_id');
    }

    /** The name shown in the interface: the system Regular User role is called "User". */
    public function displayName(): string
    {
        return $this->slug === 'regular-user' ? 'User' : (string) $this->name;
    }
}
