{{-- Row actions for an account. Each entry appears only when the policy allows it; the server checks again. --}}
@php $routes = $account->isAdmin() ? 'admin.admins' : 'admin.users'; @endphp
<x-dropdown-actions :label="'Actions for '.$account->full_name">
    @can('view', $account)
        <x-dropdown-item :href="route($routes.'.show', $account->reference)" icon="bi-person">View profile</x-dropdown-item>
    @endcan
    @can('update', $account)
        <x-dropdown-item :href="route($routes.'.edit', $account->reference)" icon="bi-pencil">Edit profile</x-dropdown-item>
    @endcan
    @can('managePermissions', $account)
        <x-dropdown-item :href="route('admin.admins.permissions', $account->reference)" icon="bi-shield-check">Manage permissions</x-dropdown-item>
    @endcan
    @if ($account->isLocked())
        @can('unlock', $account)
            <x-dropdown-item :action="route('admin.accounts.unlock', $account->reference)" icon="bi-unlock">Unlock account</x-dropdown-item>
        @endcan
    @endif
    @can('sendPasswordReset', $account)
        <x-dropdown-item :action="route('admin.accounts.password-link', $account->reference)" icon="bi-key">{{ $account->isActivated() ? 'Send password reset link' : 'Send set-password link again' }}</x-dropdown-item>
    @endcan
</x-dropdown-actions>
