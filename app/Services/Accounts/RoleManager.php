<?php

namespace App\Services\Accounts;

use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\Logging\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Roles and their workspace (own-scope) permissions (I-1; Matrix "Rules for custom roles").
 *
 * - Custom roles for Users: created, edited and deleted under admin.roles.*.
 * - The Admin and User system roles: their workspace permissions can be changed by the Super Admin only
 *   (owner approval, 12 Dec 2026, amending Matrix section C "Can be edited: No"). Their name stays, and they
 *   can never be deleted, because new accounts get them by default.
 * - The Super Admin role stays fixed, so the single Super Admin can never lock themselves out.
 *
 * A role holds own-scope keys only, never an admin-scope key: an Admin's administrative permissions are
 * granted per Admin (N-1). Self-service modules are always on; view is added for any action; dependencies
 * are added automatically. A role still assigned to a user cannot be deleted. Every change is audited and
 * applies on the next request.
 */
final class RoleManager
{
    /** Matrix dependency table: granting the key on the left also grants the keys on the right. */
    public const DEPENDENCIES = [
        'transactions.create' => ['accounts.view', 'categories.view'],
        'transactions.edit' => ['accounts.view', 'categories.view'],
        'loans.*' => ['transactions.view'],
        'emi.*' => ['transactions.view'],
        'subscriptions.*' => ['transactions.view'],
        'reconciliation.*' => ['accounts.view', 'transactions.view'],
        'budgets.*' => ['categories.view'],
        'reports.view' => ['transactions.view'],
        'analytics.view' => ['transactions.view'],
        'annual_review.view' => ['transactions.view'],
        'month_comparison.view' => ['transactions.view'],
        'snapshots.view' => ['transactions.view'],
    ];

    public function __construct(private readonly AuditLogger $audit, private readonly PermissionService $permissions) {}

    /** Own-scope keys grouped by module, without the always-on self-service modules. @return array<string, list<array{key: string, action: string, description: string}>> */
    public function catalogue(): array
    {
        $rows = DB::table('permissions')->where('scope', 'own')->whereNotIn('module', PermissionService::ALWAYS_ON_MODULES)->orderBy('module')->orderBy('key')->get(['key', 'module', 'action', 'description']);
        $grouped = [];
        foreach ($rows as $row) {
            $grouped[$row->module][] = ['key' => $row->key, 'action' => $row->action, 'description' => $row->description];
        }

        return $grouped;
    }

    /** @param  list<string>  $keys */
    public function create(User $actor, string $name, ?string $description, array $keys): Role
    {
        return DB::transaction(function () use ($actor, $name, $description, $keys): Role {
            $role = new Role;
            $role->forceFill([
                'name' => trim($name),
                'slug' => $this->uniqueSlug($name),
                'user_type' => 'regular',
                'is_system' => false,
                'description' => $description,
            ])->save();

            $final = $this->writeKeys($role, $keys);
            $this->audit->log('role.created', $actor, null, 'roles', ['role' => $role->slug, 'permission_count' => count($final)]);

            return $role;
        });
    }

    /** @param  list<string>  $keys */
    public function update(User $actor, Role $role, string $name, ?string $description, array $keys): void
    {
        $this->guardEditable($actor, $role);

        DB::transaction(function () use ($actor, $role, $name, $description, $keys): void {
            $before = $role->permissions()->where('permissions.scope', 'own')->pluck('key')->all();
            // A system role keeps its name (accounts and the seeder find it by slug); the description may change.
            $role->forceFill(['name' => $role->is_system ? $role->name : trim($name), 'description' => $description])->save();
            $after = $this->writeKeys($role, $keys);

            $this->audit->log('role.updated', $actor, null, 'roles', [
                'role' => $role->slug,
                'system' => (bool) $role->is_system,
                'added' => array_values(array_diff($after, $before)),
                'removed' => array_values(array_diff($before, $after)),
            ], 'role', $role->slug);
        });

        $this->permissions->flush();
    }

    public function delete(User $actor, Role $role): void
    {
        $this->guardCustom($role);
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'This role is still assigned to users. Assign them another role first.']);
        }

        DB::transaction(function () use ($actor, $role): void {
            DB::table('role_permissions')->where('role_id', $role->getKey())->delete();
            $this->audit->log('role.deleted', $actor, null, 'roles', ['role' => $role->slug]);
            $role->delete();
        });
    }

    /**
     * Normalise the requested keys (own-scope only, view implied by other actions, dependencies added) and
     * store them. @param  list<string>  $requested @return list<string>
     */
    public function writeKeys(Role $role, array $requested): array
    {
        $own = DB::table('permissions')->where('scope', 'own')->pluck('id', 'key')->all();
        $alwaysOn = DB::table('permissions')->where('scope', 'own')->whereIn('module', PermissionService::ALWAYS_ON_MODULES)->pluck('key')->all();

        $invalid = array_diff($requested, array_keys($own));
        if ($invalid !== []) {
            throw ValidationException::withMessages(['permissions' => 'A User role can hold only personal workspace permissions.']);
        }

        $keys = array_fill_keys(array_merge($requested, $alwaysOn), true);

        // An action without its module's view permission is meaningless: view is added.
        foreach (array_keys($keys) as $key) {
            $view = Str::before($key, '.').'.view';
            if (isset($own[$view])) {
                $keys[$view] = true;
            }
        }
        foreach (self::DEPENDENCIES as $trigger => $needs) {
            $matches = str_ends_with($trigger, '.*')
                ? array_filter(array_keys($keys), fn ($k) => str_starts_with($k, Str::before($trigger, '*')))
                : (isset($keys[$trigger]) ? [$trigger] : []);
            if ($matches !== []) {
                foreach ($needs as $need) {
                    $keys[$need] = true;
                }
            }
        }

        $final = array_values(array_intersect(array_keys($keys), array_keys($own)));
        sort($final);

        // Only the role's workspace keys are replaced; any other row is left as it is.
        DB::table('role_permissions')->where('role_id', $role->getKey())->whereIn('permission_id', array_values($own))->delete();
        $now = now('UTC');
        DB::table('role_permissions')->insert(array_map(fn ($key) => ['role_id' => $role->getKey(), 'permission_id' => $own[$key], 'created_at' => $now, 'updated_at' => $now], $final));

        return $final;
    }

    /** Whether $actor may change this role's permissions (see the class comment). */
    public function canEdit(User $actor, Role $role): bool
    {
        if ($role->slug === 'super-admin') {
            return false;
        }
        if ($role->is_system) {
            return $actor->isSuperAdmin() && in_array($role->slug, ['admin', 'regular-user'], true);
        }

        return $role->user_type?->value === 'regular';
    }

    private function guardEditable(User $actor, Role $role): void
    {
        if (! $this->canEdit($actor, $role)) {
            throw ValidationException::withMessages(['role' => $role->slug === 'super-admin'
                ? 'The Super Admin role always keeps every permission, so it cannot be changed.'
                : 'Only the Super Admin can change a system role.']);
        }
    }

    private function guardCustom(Role $role): void
    {
        if ($role->is_system || $role->user_type?->value !== 'regular') {
            throw ValidationException::withMessages(['role' => 'System roles cannot be deleted.']);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'role';
        $slug = $base;
        for ($i = 2; DB::table('roles')->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
