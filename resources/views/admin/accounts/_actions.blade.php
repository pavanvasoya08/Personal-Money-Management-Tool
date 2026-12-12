{{--
    Row actions for an account, as icon buttons with tooltips. Each appears only when the policy allows it;
    the server checks again.
--}}
@php $routes = $account->isAdmin() ? 'admin.admins' : 'admin.users'; @endphp
<div class="pmm-row-actions" role="group" aria-label="Actions for {{ $account->full_name }}">
    @can('view', $account)
        <x-row-action icon="icon-eye" label="View profile" :href="route($routes.'.show', $account->reference)" />
    @endcan
    @can('update', $account)
        <x-row-action icon="icon-pencil" label="Edit profile" :href="route($routes.'.edit', $account->reference)" />
    @endcan
    @can('managePermissions', $account)
        <x-row-action icon="icon-shield-check" label="Manage permissions" :href="route('admin.admins.permissions', $account->reference)" />
    @endcan
    @if ($account->isLocked())
        @can('unlock', $account)
            <x-row-action icon="icon-lock-open" label="Unlock account" :action="route('admin.accounts.unlock', $account->reference)" />
        @endcan
    @endif
    @can('sendPasswordReset', $account)
        <x-row-action icon="icon-key-round" :label="$account->isActivated() ? 'Send password reset link' : 'Send set-password link again'" :action="route('admin.accounts.password-link', $account->reference)" />
    @endcan
</div>
