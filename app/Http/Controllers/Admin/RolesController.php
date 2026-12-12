<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Accounts\RoleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Roles for Regular Users (I-1). System roles are read-only; custom roles hold own-scope keys only. */
class RolesController extends Controller
{
    public function __construct(private readonly RoleManager $roles) {}

    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        $default = DB::table('role_permissions')->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->where('roles.slug', 'regular-user')->pluck('permissions.key')->all();

        return view('admin.roles.form', ['role' => null, 'catalogue' => $this->roles->catalogue(), 'selected' => $default, 'locked' => false]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $role = $this->roles->create($request->user(), $data['name'], $data['description'] ?? null, $data['permissions'] ?? []);

        return redirect()->route('admin.roles.edit', $role->slug)->with('toasts', [['title' => 'Role created', 'message' => 'Assign it to Regular Users from their profile.']]);
    }

    public function edit(string $role): View
    {
        $role = Role::query()->where('slug', $role)->firstOrFail();

        return view('admin.roles.form', [
            'role' => $role,
            'catalogue' => $this->roles->catalogue(),
            'selected' => $role->permissions()->pluck('key')->all(),
            'locked' => $role->is_system || $role->user_type?->value !== 'regular',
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
        ]);
    }
}
