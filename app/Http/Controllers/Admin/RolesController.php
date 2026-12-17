<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Accounts\RoleManager;
use App\Services\Authorization\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Roles (I-1): custom User roles; custom roles for Admins (Super Admin only, 17 Dec 2026); and the Admin and
 * User system roles, which only the Super Admin may change.
 */
class RolesController extends Controller
{
    public function __construct(private readonly RoleManager $roles) {}

    public function index(Request $request): View
    {
        $roles = Role::query()->withCount('users')->orderByDesc('is_system')->orderBy('user_type')->orderBy('name')->get();

        // Workspace modules each role can use (the always-on self-service modules are not counted), as on the canvas.
        $counts = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('permissions.scope', 'own')->whereNotIn('permissions.module', PermissionService::ALWAYS_ON_MODULES)
            ->select('role_permissions.role_id', DB::raw('COUNT(*) as n'))->groupBy('role_permissions.role_id')->pluck('n', 'role_id');

        return view('admin.roles.index', [
            'roles' => $roles,
            'counts' => $counts,
            'total' => DB::table('permissions')->where('scope', 'own')->whereNotIn('module', PermissionService::ALWAYS_ON_MODULES)->count(),
            'editable' => $roles->filter(fn (Role $r) => $this->roles->canEdit($request->user(), $r))->pluck('slug')->flip(),
        ]);
    }

    public function create(Request $request): View
    {
        // A role for Admins starts from the Admin system role; a role for Users from the User system role.
        $for = $request->query('for') === 'admin' && $request->user()->isSuperAdmin() ? 'admin' : 'regular';
        $default = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', $for === 'admin' ? 'admin' : 'regular-user')
            ->where('permissions.scope', 'own')->pluck('permissions.key')->all();

        return view('admin.roles.form', [
            'role' => null, 'catalogue' => $this->roles->catalogue(), 'selected' => $default, 'locked' => false,
            'for' => $for, 'canChooseFor' => $request->user()->isSuperAdmin(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $for = $request->input('for') === 'admin' ? 'admin' : 'regular';
        $role = $this->roles->create($request->user(), $data['name'], $data['description'] ?? null, $data['permissions'] ?? [], $for);

        return redirect()->route('admin.roles.edit', $role->slug)->with('toasts', [['title' => 'Role created', 'message' => $for === 'admin'
            ? 'Give it to Admins from their profile (Edit profile).'
            : 'Assign it to Users from their profile.']]);
    }

    public function edit(Request $request, string $role): View
    {
        $role = Role::query()->where('slug', $role)->firstOrFail();

        return view('admin.roles.form', [
            'role' => $role,
            'catalogue' => $this->roles->catalogue(),
            'selected' => $role->permissions()->pluck('key')->all(),
            'locked' => ! $this->roles->canEdit($request->user(), $role),
            'for' => $role->user_type?->value === 'admin' ? 'admin' : 'regular',
            'canChooseFor' => false,
        ]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $role = Role::query()->where('slug', $role)->firstOrFail();
        $data = $this->validated($request, $role);
        $this->roles->update($request->user(), $role, $data['name'], $data['description'] ?? null, $data['permissions'] ?? []);

        return back()->with('toasts', [['title' => 'Role saved', 'message' => 'Changes apply to its members from their next page and are in the audit log.']]);
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        $role = Role::query()->where('slug', $role)->firstOrFail();
        $this->roles->delete($request->user(), $role);

        return redirect()->route('admin.roles.index')->with('toasts', [['title' => 'Role deleted']]);
    }

    /** @return array{name: string, description?: ?string, permissions?: list<string>} */
    private function validated(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->getKey())],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', 'max:100'],
            'for' => ['nullable', Rule::in(['regular', 'admin'])],
        ]);
    }
}
