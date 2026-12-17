{{--
    Account profile for administrators: common profile details (I-7), status, and the permitted login and
    activity events as event, user and time only (A1-14). Never a financial value, balance or record.
--}}
@php
    $routes = $user->isAdmin() ? 'admin.admins' : 'admin.users';
    $active = $user->status === 'active';
@endphp
<x-layouts.app :title="$user->full_name" workspace="admin">
    <x-page-header :title="$user->full_name" :breadcrumbs="[['label' => $user->isAdmin() ? 'Admin accounts' : 'Users', 'href' => route($routes.'.index')], ['label' => $user->reference]]">
        <x-slot:actions>
            @can('update', $user)
                <x-button :href="route($routes.'.edit', $user->reference)" variant="default" icon="icon-pencil">Edit profile</x-button>
            @else
                <x-tooltip text="You do not have permission to edit this profile"><x-badge icon="icon-lock">Edit profile</x-badge></x-tooltip>
            @endcan
            @can('managePermissions', $user)
                <x-button :href="route('admin.admins.permissions', $user->reference)" variant="default" icon="icon-shield-check">Permissions</x-button>
            @endcan
            <x-dropdown-actions text="More actions">
                @can('changeStatus', $user)
                    <x-dropdown-item modal="status-modal" :icon="$active ? 'icon-circle-pause' : 'icon-circle-play'">{{ $active ? 'Deactivate' : 'Activate' }}</x-dropdown-item>
                @endcan
                @if ($user->isLocked())
                    @can('unlock', $user)
                        <x-dropdown-item :action="route('admin.accounts.unlock', $user->reference)" icon="icon-lock-open">Unlock account</x-dropdown-item>
                    @endcan
                @endif
                @can('sendPasswordReset', $user)
                    <x-dropdown-item :action="route('admin.accounts.password-link', $user->reference)" icon="icon-key-round">{{ $user->isActivated() ? 'Send password reset link' : 'Send set-password link again' }}</x-dropdown-item>
                @endcan
                @can('revokeSessions', $user)
                    <x-dropdown-item modal="revoke-modal" icon="icon-log-out">Sign out all devices</x-dropdown-item>
                @endcan
                @can('resetTwoFactor', $user)
                    <x-dropdown-item modal="twofactor-modal" icon="icon-shield-x">Reset two-step verification</x-dropdown-item>
                @endcan
                @can('delete', $user)
                    <x-dropdown-item divider />
                    <x-dropdown-item modal="delete-modal" icon="icon-octagon-x" :danger="true">Delete permanently</x-dropdown-item>
                @endcan
            </x-dropdown-actions>
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-xl-4">
            <x-section>
                <div class="text-center py-2">
                    @if ($user->profile_photo_path)
                        <img src="{{ \App\View\AccountSummary::photoUrl($user) }}" alt="Profile photo of {{ $user->full_name }}" class="rounded-circle object-fit-cover" width="96" height="96">
                    @else
                        <x-avatar :name="$user->full_name" size="xl" />
                    @endif
                    <div class="fw-semibold fs-md mt-3">{{ $user->full_name }}</div>
                    <div class="text-muted fs-sm">{{ $user->email }}</div>
                    @if ($canStatus)<div class="mt-2"><x-account.status :user="$user" /></div>@endif
                </div>
                <x-account.kv class="mt-3" :items="[
                    'Reference' => $user->reference,
                    'Account type' => $user->user_type->label(),
                    'Role' => $user->role?->displayName(),
                    'Mobile' => $user->mobile,
                    'Date of birth' => $user->date_of_birth ? \App\View\Display::date($user->date_of_birth) : null,
                    'Gender' => \App\Http\Requests\Account\ProfileRules::GENDERS[$user->gender] ?? null,
                    'Address' => collect([$user->address_line, $user->city, $user->state, $user->country])->filter()->implode(', '),
                    'Created' => \App\View\Display::date($user->created_at),
                ]" />
            </x-section>
            <div class="mt-3">@include('admin._privacy')</div>
        </div>
        <div class="col-xl-8">
            @if ($canStatus)
                <x-section title="Account and security">
                    <x-account.kv :items="[
                        'Status' => $active ? 'Active' : 'Inactive',
                        'Locked' => $user->isLocked() ? 'Yes, until '.\App\View\Display::dateTime($user->locked_until) : 'No',
                        'Password set' => $user->isActivated() ? 'Yes' : 'Not yet — welcome link sent',
                        'Two-step verification' => $user->usesTwoFactor() ? 'On (email code)' : ($user->two_factor_reset_required ? 'Reset — set up at next sign-in' : 'Off'),
                        'Last sign-in' => \App\View\Display::dateTime($user->last_login_at),
                        'Active sessions' => (string) $activeSessions,
                    ]" />
                    @can('assignRole', $user)
                        <form method="POST" action="{{ route('admin.accounts.role', $user->reference) }}" class="d-flex gap-2 align-items-end mt-3 flex-wrap">
                            @csrf @method('PUT')
                            <x-form.select name="role_id" label="Role" :options="$roles->all()" :value="$user->role_id" col="mb-0" />
                            <x-button type="submit" variant="default">Change role</x-button>
                        </form>
                    @endcan
                </x-section>
            @endif

            @if ($user->isAdmin())
                <x-section title="Administrative permissions" class="mt-3">
                    <div class="fs-sm text-muted mb-1">Through the Admin role</div>
                    @foreach ($roleGrants as $key)
                        <span class="pmm-badge badge-neutral mono me-1 mb-1">{{ $key }}</span>
                    @endforeach
                    <div class="fs-sm text-muted mb-1 mt-2">Granted to this Admin</div>
                    @forelse ($grants as $key)
                        <span class="pmm-badge badge-primary mono me-1 mb-1">{{ $key }}</span>
                    @empty
                        <p class="text-muted mb-0">Nothing else yet.</p>
                    @endforelse
                </x-section>
            @endif

            @if ($logins !== null)
                <x-section title="Sign-in history" class="mt-3" body-class="px-3 py-1">
                    <ul class="pmm-timeline my-2">
                        @forelse ($logins as $row)
                            @php $ok = in_array($row->event, ['login_success', 'logout', 'password_changed', 'password_reset'], true); @endphp
                            <li><span class="pmm-timeline-dot tone-{{ $ok ? 'income' : 'expense' }}" aria-hidden="true"><i class="{{ $ok ? 'icon-check' : 'icon-x' }}"></i></span>
                                <div class="fs-sm fw-semibold">{{ \App\Http\Controllers\Account\HistoryController::LOGIN_EVENTS[$row->event][0] ?? \App\View\Display::event($row->event) }}</div>
                                <div class="fs-xs text-muted">{{ \App\View\Display::dateTime($row->created_at) }}</div></li>
                        @empty
                            <li class="text-muted fs-sm">No sign-in events yet.</li>
                        @endforelse
                    </ul>
                </x-section>
            @endif

            @if ($activity !== null)
                <x-section title="Activity" class="mt-3" body-class="px-3 py-1">
                    <ul class="pmm-timeline my-2">
                        @forelse ($activity as $row)
                            <li><span class="pmm-timeline-dot tone-primary" aria-hidden="true"><i class="icon-activity"></i></span>
                                <div class="fs-sm"><strong>{{ \App\View\Display::event($row->event) }}</strong> @if ($row->safe_reference)· <span class="ref">{{ $row->safe_reference }}</span>@endif</div>
                                <div class="fs-xs text-muted">{{ \App\View\Display::dateTime($row->created_at) }}</div></li>
                        @empty
                            <li class="text-muted fs-sm">No activity yet.</li>
                        @endforelse
                    </ul>
                    <p class="fs-xs text-muted mb-2">Amounts, descriptions and other financial details are never shown here.</p>
                </x-section>
            @endif
        </div>
    </div>

    <x-slot:drawers>
        @can('changeStatus', $user)
            <x-confirm-modal id="status-modal" :title="($active ? 'Deactivate ' : 'Activate ').$user->full_name.'?'" :action="route('admin.accounts.status', [$user->reference, 'status' => $active ? 'inactive' : 'active'])" :tone="$active ? 'danger' : 'primary'" icon="icon-user-cog" :confirm-label="$active ? 'Deactivate' : 'Activate'">
                {{ $active ? 'They will be signed out and cannot sign in until reactivated. Their data is kept.' : 'They will be able to sign in again.' }}
            </x-confirm-modal>
        @endcan
        @can('revokeSessions', $user)
            <x-confirm-modal id="revoke-modal" :title="'Sign '.$user->full_name.' out of all devices?'" :action="route('admin.accounts.revoke-sessions', $user->reference)" tone="danger" icon="icon-log-out" confirm-label="Sign out all devices">Every active session ends immediately, including remembered devices.</x-confirm-modal>
        @endcan
        @can('resetTwoFactor', $user)
            <x-modal id="twofactor-modal" title="Reset two-step verification?">
                <form method="POST" action="{{ route('admin.accounts.reset-two-factor', $user->reference) }}" id="twofactor-form" novalidate>
                    @csrf
                    <p class="text-muted">{{ $user->full_name }} will be signed out of every device, emailed, and asked to set up the email code again at their next sign-in. This is recorded in the audit log.</p>
                    <x-form.input name="password" type="password" label="Your password" :required="true" autocomplete="current-password" id="twofactor-password" />
                </form>
                <x-slot:footer>
                    <x-button variant="default" data-bs-dismiss="modal">Cancel</x-button>
                    <x-button type="submit" form="twofactor-form" variant="danger">Reset</x-button>
                </x-slot:footer>
            </x-modal>
        @endcan
        @can('delete', $user)
            <x-confirm-modal id="delete-modal" :title="'Permanently delete '.$user->full_name.'?'" :action="route('admin.accounts.destroy', $user->reference)" method="DELETE" tone="danger" icon="icon-octagon-x" :phrase="$user->email" confirm-label="Delete permanently" note="Deactivating is usually the better choice. This cannot be undone.">
                The account and its private workspace are erased in the background. Nobody sees the data removed.
            </x-confirm-modal>
        @endcan
    </x-slot:drawers>
</x-layouts.app>
