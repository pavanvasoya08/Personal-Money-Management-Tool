<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Http\Controllers\Admin\Concerns\ResolvesAccounts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ProfileRules;
use App\Http\Requests\Admin\AccountRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\AccountAdministration;
use App\Services\Accounts\AccountProvisioner;
use App\Services\Accounts\AdminGrantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Regular User accounts (route type "regular", keys admin.users.*) and Admin accounts (type "admin",
 * Reserved keys admin.admins.*). Lists and profiles show account and security details only — never a balance,
 * transaction, count, total or any other financial value (A1-01, I-7).
 */
class AccountsController extends Controller
{
    use ResolvesAccounts;

    public function index(Request $request, string $type): View
    {
        $actor = $request->user();
        $isRegular = $type === 'regular';
        $canProfile = Gate::allows($isRegular ? 'admin.users.view_profile' : 'admin.admins.view');
        $canStatus = Gate::allows($isRegular ? 'admin.users.view_status' : 'admin.admins.view');

        $sorts = ['name' => 'full_name', 'created' => 'created_at'] + ($canStatus ? ['last_sign_in' => 'last_login_at'] : []);
        $sort = is_string($request->query('sort')) && array_key_exists($request->query('sort'), $sorts) ? $request->query('sort') : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->query('per_page'), [10, 25, 50, 100], true) ? (int) $request->query('per_page') : 25;

        $query = User::query()->with('role:id,name,slug')->where('user_type', $type)
            ->when($request->filled('q'), function ($q) use ($request, $canProfile): void {
                $term = '%'.str_replace(['%', '_'], ['\%', '\_'], (string) $request->query('q')).'%';
                $q->where(fn ($w) => $w->where('full_name', 'like', $term)->orWhere('reference', 'like', $term)->when($canProfile, fn ($x) => $x->orWhere('email', 'like', $term)));
            })
            ->when($canStatus && in_array($request->query('status'), ['active', 'inactive'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->when($canStatus && $request->query('status') === 'locked', fn ($q) => $q->where('locked_until', '>', now('UTC')))
            ->when($canStatus && $request->query('status') === 'pending', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($isRegular && $request->filled('role'), fn ($q) => $q->where('role_id', $request->query('role')))
            ->orderBy($sorts[$sort], $dir);

        $grantCounts = $isRegular ? collect() : DB::table('admin_permission_grants')->join('permissions', 'permissions.id', '=', 'admin_permission_grants.permission_id')
            ->where('permissions.admin_default', 0)->select('user_id', DB::raw('COUNT(*) as n'))->groupBy('user_id')->pluck('n', 'user_id');

        return view('admin.accounts.index', [
            'type' => $type,
            'accounts' => $query->paginate($perPage)->withQueryString(),
            'roles' => $isRegular ? Role::query()->where('user_type', 'regular')->orderBy('name')->get(['id', 'name', 'slug'])->mapWithKeys(fn (Role $r) => [$r->id => $r->displayName()]) : collect(),
            'canProfile' => $canProfile,
            'canStatus' => $canStatus,
            'canCreate' => Gate::allows($isRegular ? 'admin.users.create' : 'admin.admins.create'),
            'grantCounts' => $grantCounts,
            'actor' => $actor,
        ]);
    }

    /** Role choices for an account type: User roles for Users, Admin roles (system and custom) for Admins. */
    private function roleOptions(string $type): Collection
    {
        return Role::query()->where('user_type', $type === 'admin' ? 'admin' : 'regular')->orderByDesc('is_system')->orderBy('name')->get(['id', 'name', 'slug'])
            ->mapWithKeys(fn (Role $r) => [$r->id => $r->displayName()]);
    }

    public function create(string $type): View
    {
        return view('admin.accounts.form', [
            'type' => $type,
            'account' => null,
            // Choosing a role at creation needs the role-assignment permission too (for Admins: the Super Admin,
            // who alone creates Admins); otherwise the default User or Admin role.
            'roles' => $type === 'admin' || Gate::allows('admin.users.assign_role') ? $this->roleOptions($type) : collect(),
            'genders' => ProfileRules::GENDERS,
        ]);
    }

    public function store(AccountRequest $request, AccountProvisioner $provisioner, string $type): RedirectResponse
    {
        $details = $request->validated();
        if ($type !== 'admin' && ! Gate::allows('admin.users.assign_role')) {
            unset($details['role_id']);
        }
        $user = $provisioner->create($request->user(), $type === 'admin' ? UserType::Admin : UserType::Regular, $details, sendWelcome: false);
        $sent = $request->boolean('send_welcome', true) ? $provisioner->sendWelcome($user) : null;

        return redirect()->route($type === 'admin' ? 'admin.admins.show' : 'admin.users.show', $user->reference)->with('toasts', [[
            'title' => $type === 'admin' ? 'Admin created' : 'User created',
            'message' => match ($sent) {
                true => 'A welcome email with a set-password link was sent.',
                false => 'The account was created, but the welcome email could not be sent. Use "Send password link" to try again.',
                null => 'No welcome email was sent yet. Use "Send password link" when you are ready.',
            },
            'tone' => $sent === false ? 'warning' : 'success',
        ]]);
    }

    public function show(Request $request, string $account, string $type): View
    {
        $user = $this->account($account, $type);
        $this->authorize('view', $user);
        $actor = $request->user();

        $logins = Gate::allows('admin.login_history.view')
            ? DB::table('admin_login_view')->where('user_reference', $user->reference)->orderByDesc('created_at')->limit(10)->get()
            : null;
        $activity = Gate::allows('admin.activity.view')
            ? DB::table('admin_activity_view')->where('user_reference', $user->reference)->orderByDesc('created_at')->limit(10)->get()
            : null;

        return view('admin.accounts.show', [
            'type' => $type,
            'user' => $user->load('role:id,name,slug'),
            'actor' => $actor,
            'canStatus' => Gate::allows('viewStatus', $user),
            'activeSessions' => Gate::allows('viewStatus', $user) ? DB::table('sessions')->where('user_id', $user->getKey())->count() : null,
            'grants' => $type === 'admin' ? app(AdminGrantManager::class)->granted($user) : [],
            'roleGrants' => $type === 'admin' ? app(AdminGrantManager::class)->fromRole() : [],
            'logins' => $logins,
            'activity' => $activity,
            'roles' => $this->roleOptions($type),
            'timezone' => $actor->settings?->timezone ?? config('pmm.default_user_timezone'),
        ]);
    }

    public function edit(string $account, string $type): View
    {
        $user = $this->account($account, $type);
        $this->authorize('update', $user);

        // The role can be changed here too, when the actor may assign it (Users: admin.users.assign_role;
        // Admins: the Super Admin only).
        $roles = Gate::allows('assignRole', $user) ? $this->roleOptions($type) : collect();

        return view('admin.accounts.form', ['type' => $type, 'account' => $user, 'roles' => $roles, 'genders' => ProfileRules::GENDERS]);
    }

    public function update(AccountRequest $request, AccountAdministration $admin, string $account, string $type): RedirectResponse
    {
        $user = $this->account($account, $type);
        $this->authorize('update', $user);

        $changed = $admin->updateProfile($request->user(), $user, $request->safe()->except(['send_welcome', 'role_id']));

        $roleId = $request->validated('role_id');
        if (filled($roleId) && $roleId !== $user->role_id) {
            $this->authorize('assignRole', $user);
            $admin->assignRole($request->user(), $user, Role::query()->findOrFail($roleId));
            $changed[] = 'role';
        }

        return redirect()->route($type === 'admin' ? 'admin.admins.show' : 'admin.users.show', $user->reference)->with('toasts', [[
            'title' => $changed === [] ? 'Nothing to save' : 'Profile updated',
            'message' => $changed === [] ? null : 'The change was recorded in the audit log.'.(array_intersect($changed, ['email', 'mobile']) ? ' The user has been informed by email.' : ''),
            'tone' => $changed === [] ? 'info' : 'success',
        ]]);
    }
}
