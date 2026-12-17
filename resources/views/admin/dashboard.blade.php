{{--
    Administration dashboard, as on the owner-approved design canvas: four account and security figures, the
    latest activity and what needs attention. Each part behind its own permission (N-1). Never financial data.
--}}
@use('App\View\Display')
<x-layouts.app title="Admin dashboard" workspace="admin">
    <x-page-header title="Admin dashboard">
        @if ($super || auth()->user()->can('admin.users.create'))
            <x-slot:actions>
                <x-button :href="route('admin.users.create')" icon="icon-user-plus">Create user</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <div class="row g-3 mb-3">
        @isset($stats['regular'])
            <div class="col-6 col-xl-3"><x-stat-card label="Users">{{ $stats['regular']['total'] }}<x-slot:foot>{{ $stats['regular']['month'] }} joined this month</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['signins_today'])
            <div class="col-6 col-xl-3"><x-stat-card label="Signed in today">{{ $stats['signins_today'] }}</x-stat-card></div>
            <div class="col-6 col-xl-3"><x-stat-card label="Failed sign-ins" :tone="$stats['failed_today'] > 0 ? 'warning' : null">{{ $stats['failed_today'] }}<x-slot:foot>today</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['locked'])
            <div class="col-6 col-xl-3"><x-stat-card label="Locked accounts" :tone="$stats['locked'] > 0 ? 'expense' : null">{{ $stats['locked'] }}<x-slot:foot>Unlock after {{ \App\Support\AppSettings::int('password.lock_minutes') }} minutes</x-slot:foot></x-stat-card></div>
        @endisset
    </div>

    <div class="row g-3">
        @if ($activity !== null)
            <div class="col-xl-6">
                <x-section title="Latest activity" class="h-100">
                    <x-slot:actions><x-button :href="route('admin.activity')" variant="plain" size="sm">Activity logs</x-button></x-slot:actions>
                    @forelse ($activity as $row)
                        <div class="pmm-dash-line">
                            <span class="min-w-0">
                                <span class="d-block pmm-cell-title text-truncate">{{ Display::event($row->event) }}</span>
                                <span class="pmm-cell-sub">{{ $row->user_full_name }}@if ($row->safe_reference) · <span class="ref">{{ $row->safe_reference }}</span>@endif · {{ Display::dateTime($row->created_at) }}</span>
                            </span>
                        </div>
                    @empty
                        <x-state kind="empty" title="No activity yet">Account and security events appear here.</x-state>
                    @endforelse
                </x-section>
            </div>
        @endif
        @if ($attention !== null)
            <div class="col-xl-6">
                <x-section title="Needs attention" class="h-100">
                    @foreach ($attention['locked'] as $u)
                        <a class="pmm-dash-line" href="{{ route('admin.users.show', $u->reference) }}">
                            <span class="min-w-0">
                                <span class="d-block pmm-cell-title text-truncate">{{ $u->full_name }} is locked</span>
                                <span class="pmm-cell-sub">Until {{ Display::dateTime($u->locked_until) }}</span>
                            </span>
                            <x-badge tone="danger">Locked</x-badge>
                        </a>
                    @endforeach
                    @if ($attention['pending'] > 0)
                        <a class="pmm-dash-line" href="{{ route('admin.users.index') }}">
                            <span class="min-w-0">
                                <span class="d-block pmm-cell-title">Waiting for password setup</span>
                                <span class="pmm-cell-sub">{{ $attention['pending'] }} {{ \Illuminate\Support\Str::plural('account', $attention['pending']) }}</span>
                            </span>
                            <x-badge tone="warning">Pending</x-badge>
                        </a>
                    @endif
                    @if ($attention['locked']->isEmpty() && $attention['pending'] === 0)
                        <x-state kind="empty" title="Nothing needs attention">No locked accounts and no pending invitations.</x-state>
                    @endif
                </x-section>
            </div>
        @endif
    </div>
</x-layouts.app>
