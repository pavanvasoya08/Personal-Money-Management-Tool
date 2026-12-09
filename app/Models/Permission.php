<?php

namespace App\Models;

use App\Enums\PermissionScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table 8: permissions — seeded from the Roles & Permissions Matrix; never edited in the interface.
 *
 * Deletion: configuration/content (class E).
 */
class Permission extends Model
{
    use HasUlids;

    protected $table = 'permissions';

    /** Business input only: owner, references, authorship, cached figures and Recycle Bin columns are set by services. */
    protected $fillable = []; // Catalogue and history rows are written by seeders and services only.

    protected function casts(): array
    {
        return [
            'scope' => PermissionScope::class,
            'admin_grantable' => 'boolean',
            'admin_default' => 'boolean',
        ];
    }

    /** @return HasMany<RolePermission, $this> */
    public function rolePermissions(): HasMany
    {
        return $this->hasMany(RolePermission::class, 'permission_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_permissions')->withTimestamps();
    }

    public function scopeOwnScope(Builder $query): Builder
    {
        return $query->where('scope', PermissionScope::Own->value);
    }

    public function scopeAdminScope(Builder $query): Builder
    {
        return $query->where('scope', PermissionScope::Admin->value);
    }

    /** Keys the Super Admin may grant to an Admin (N-1). Reserved keys are never grantable. */
    public function scopeGrantable(Builder $query): Builder
    {
        return $query->where('scope', PermissionScope::Admin->value)->where('admin_grantable', true);
    }
}
