<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ProfileRules;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Services\Accounts\ContactChangeService;
use App\Services\Logging\ActivityLogger;
use App\Support\Mask;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * My Profile (MRD Part 22; Matrix "My Profile"): the user's own details. Role, permissions, user type and
 * account status are administrator-controlled and never editable here.
 */
class ProfileController extends Controller
{
    public function __construct(private readonly ActivityLogger $activity) {}

    public function show(Request $request): View
    {
        $user = $request->user();

        return view('account.profile', [
            'user' => $user,
            'genders' => ProfileRules::GENDERS,
            'pendingEmail' => DB::table('email_change_requests')->where('user_id', $user->getKey())->whereNull('verified_at')->whereNull('cancelled_at')->where('expires_at', '>', now('UTC'))->value('new_email'),
            'pendingMobile' => DB::table('mobile_change_requests')->where('user_id', $user->getKey())->whereNull('verified_at')->whereNull('cancelled_at')->where('expires_at', '>', now('UTC'))->value('new_mobile'),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());
        $changed = array_keys($user->getDirty());

        if ($changed !== []) {
            DB::transaction(function () use ($user, $changed): void {
                $user->save();
                $this->activity->log($user, 'profile.updated', 'profile', 'Profile details updated', $user, adminVisible: true, changes: ['fields' => $changed]);
            });
        }

        return back()->with('toasts', [['title' => $changed === [] ? 'Nothing to save' : 'Profile saved', 'tone' => $changed === [] ? 'info' : 'success']]);
    }

    public function updatePhoto(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('pmm.auth.photo_max_kb'), 'dimensions:max_width=4000,max_height=4000']]);

        $user = $request->user();
        $old = $user->profile_photo_path;
        $path = $request->file('photo')->store('profile-photos', 'local');

        DB::transaction(function () use ($user, $path): void {
            $user->forceFill(['profile_photo_path' => $path])->save();
            $this->activity->log($user, 'profile.photo_changed', 'profile', 'Profile photo changed', $user, adminVisible: true);
        });
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('toasts', [['title' => 'Photo updated']]);
    }

    public function destroyPhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->profile_photo_path) {
            Storage::disk('local')->delete($user->profile_photo_path);
            $user->forceFill(['profile_photo_path' => null])->save();
            $this->activity->log($user, 'profile.photo_removed', 'profile', 'Profile photo removed', $user, adminVisible: true);
        }

        return back()->with('toasts', [['title' => 'Photo removed']]);
    }

    public function requestEmail(Request $request, ContactChangeService $changes): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validateWithBag('email', [
            'new_email' => ['required', 'string', 'email', 'max:191', Rule::unique('users', 'email')],
            'current_password' => ['required', 'string', 'current_password:web'],
        ], ['current_password.current_password' => 'The current password is not correct.', 'new_email.unique' => 'That email address is already used by an account (or is already yours).']);

        $changes->requestEmailChange($user, $data['new_email']);

        return back()->with('toasts', [['title' => 'Check the new inbox', 'message' => 'We sent a confirmation link to '.Mask::email($data['new_email']).'. Your current email stays in use until you confirm.', 'tone' => 'info']]);
    }

    public function requestMobile(Request $request, ContactChangeService $changes): RedirectResponse
    {
        $data = $request->validateWithBag('mobile', [
            'new_mobile' => ['required', ...array_slice(ProfileRules::mobile(), 1)],
            'current_password' => ['required', 'string', 'current_password:web'],
        ], ['current_password.current_password' => 'The current password is not correct.', 'new_mobile.regex' => 'Enter a valid mobile number, for example +91 98200 12345.']);

        $changes->requestMobileChange($request->user(), $data['new_mobile']);

        return back()->with('toasts', [['title' => 'Check your email', 'message' => 'We sent a confirmation link to your registered email address.', 'tone' => 'info']]);
    }
}
