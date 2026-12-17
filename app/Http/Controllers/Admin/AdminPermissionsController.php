<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ResolvesAccounts;
use App\Http\Controllers\Controller;
use App\Services\Accounts\AdminGrantManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** The Super Admin's per-Admin administrative grants (N-1). Reserved keys are shown locked and refused (422). */
class AdminPermissionsController extends Controller
{
    use ResolvesAccounts;

    public const GROUPS = [
        'admin.users' => 'Users',
        'admin.roles' => 'Roles',
        'admin.settings' => 'Application settings',
        'admin.payment_methods' => 'Payment methods',
        'admin.login_history' => 'Login history',
        'admin.activity' => 'Activity logs',
        'admin.audit' => 'Audit logs',
        'admin.admins' => 'Admin accounts (reserved)',
        'admin.help' => 'Help Center (reserved)',
    ];

    public function edit(string $account, AdminGrantManager $grants): View
    {
        $admin = $this->account($account, 'admin');
        $this->authorize('managePermissions', $admin);

        $all = DB::table('permissions')->where('scope', 'admin')->orderBy('key')->get(['key', 'module', 'description', 'admin_grantable', 'admin_default']);
        $groups = [];
        foreach ($all as $permission) {
            $groups[self::GROUPS[$permission->module] ?? Str::headline($permission->module)][] = $permission;
        }

        return view('admin.accounts.permissions', ['admin' => $admin, 'groups' => $groups, 'granted' => $grants->granted($admin), 'fromRole' => $grants->fromRole()]);
    }

    public function update(Request $request, string $account, AdminGrantManager $grants): RedirectResponse
    {
        $admin = $this->account($account, 'admin');
        $this->authorize('managePermissions', $admin);
        $data = $request->validate(['permissions' => ['array'], 'permissions.*' => ['string', 'max:100']]);

        $result = $grants->sync($request->user(), $admin, array_values($data['permissions'] ?? []));

        return redirect()->route('admin.admins.permissions', $admin->reference)->with('toasts', [[
            'title' => 'Permissions saved',
            'message' => count($result['granted']).' granted, '.count($result['revoked']).' revoked. Each change is in the audit log and applies from the admin\'s next page.',
        ]]);
    }
}
