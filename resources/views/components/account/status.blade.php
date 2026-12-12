{{-- Account status for administration screens: active/inactive, locked, awaiting password setup. Never financial. --}}
@props(['user'])
<span class="d-inline-flex flex-wrap gap-1 align-items-center">
    <x-status-badge :status="$user->status === 'active' ? 'active' : 'inactive'" :label="$user->status === 'active' ? 'Active' : 'Inactive'" />
    @if ($user->isLocked())
        <x-badge tone="danger" icon="icon-lock">Locked</x-badge>
    @endif
    @if (! $user->isActivated())
        <x-badge tone="warning" icon="icon-hourglass">Password not set</x-badge>
    @endif
</span>
