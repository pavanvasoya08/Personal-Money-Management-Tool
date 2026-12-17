<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\ResolvesAccounts;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\Accounts\AccountAdministration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Account-level administrative actions. Each one is authorized by UserAccountPolicy (key + target type) and
 * the service re-checks the invariants: never the Super Admin account, never one's own account, and an Admin
 * acts on Regular Users only.
 */
class AccountActionsController extends Controller
{
    use ResolvesAccounts;

    public function __construct(private readonly AccountAdministration $admin) {}

    public function status(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('changeStatus', $user);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'inactive'])]]);

        $this->admin->setStatus($request->user(), $user, $data['status']);

        return back()->with('toasts', [['title' => $data['status'] === 'inactive' ? 'Account deactivated' : 'Account activated', 'message' => $data['status'] === 'inactive' ? 'They were signed out and cannot sign in until reactivated. Their data is kept.' : 'They can sign in again.']]);
    }

    public function unlock(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('unlock', $user);
        $this->admin->unlock($request->user(), $user);

        return back()->with('toasts', [['title' => 'Account unlocked']]);
    }

    public function passwordReset(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('sendPasswordReset', $user);
        $this->admin->sendPasswordReset($request->user(), $user);

        return back()->with('toasts', [['title' => 'Password link sent', 'message' => 'A single-use link was emailed to the account\'s own address.', 'tone' => 'info']]);
    }

    public function revokeSessions(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('revokeSessions', $user);
        $this->admin->revokeSessions($request->user(), $user);

        return back()->with('toasts', [['title' => 'All sessions ended']]);
    }

    public function resetTwoFactor(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('resetTwoFactor', $user);
        $request->validateWithBag('resetTwoFactor', ['password' => ['required', 'string']]);

        $this->admin->resetTwoFactor($request->user(), $user, (string) $request->input('password'));

        return back()->with('toasts', [['title' => 'Two-step verification reset', 'message' => 'They were signed out and will set it up again at their next sign-in.']]);
    }

    public function assignRole(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('assignRole', $user);
        $data = $request->validate(['role_id' => ['required', Rule::exists('roles', 'id')->where('user_type', $user->isAdmin() ? 'admin' : 'regular')]]);

        $this->admin->assignRole($request->user(), $user, Role::query()->findOrFail($data['role_id']));

        return back()->with('toasts', [['title' => 'Role changed', 'message' => 'It applies from their next page.']]);
    }

    public function destroy(Request $request, string $account): RedirectResponse
    {
        $user = $this->account($account);
        $this->authorize('delete', $user);
        $request->validateWithBag('delete', ['confirmation' => ['required', 'string']]);

        $this->admin->requestDeletion($request->user(), $user, (string) $request->input('confirmation'));

        return redirect()->route($user->isAdmin() ? 'admin.admins.index' : 'admin.users.index')->with('toasts', [['title' => 'Deletion started', 'message' => 'The account was deactivated and is being deleted in the background.', 'tone' => 'warning']]);
    }
}
