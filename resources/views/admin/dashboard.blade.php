{{-- Administration dashboard: account and security figures only, each behind its own permission (N-1). Never financial data. --}}
<x-layouts.app title="Administration" workspace="admin">
    <x-page-header title="Administration" :subtitle="'Signed in as '.$actor->user_type->label().'. '.($super ? 'You have every administrative permission.' : 'You see only what the Super Admin has granted you.')">
        @if ($super || auth()->user()->can('admin.users.create'))
            <x-slot:actions>
                <x-button :href="route('admin.users.create')" icon="icon-user-plus">Create user</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>
    @include('admin._privacy')

    <div class="row g-3 mb-3">
        @isset($stats['accounts'])
            <div class="col-sm-6 col-xl"><x-stat-card label="Total accounts" icon="icon-users">{{ $stats['accounts'] }}<x-slot:foot>Super Admin, Admins and Users</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['regular'])
            <div class="col-sm-6 col-xl"><x-stat-card label="Users" icon="icon-users">{{ $stats['regular']['total'] }}<x-slot:foot>{{ $stats['regular']['active'] }} active · {{ $stats['regular']['inactive'] }} inactive</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['admins'])
            <div class="col-sm-6 col-xl"><x-stat-card label="Admin accounts" icon="icon-id-card" tone="info">{{ $stats['admins']['total'] }}<x-slot:foot>{{ $stats['admins']['active'] }} active</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['locked'])
            <div class="col-sm-6 col-xl"><x-stat-card label="Locked accounts" icon="icon-lock" tone="expense">{{ $stats['locked'] }}<x-slot:foot>Unlock automatically after {{ \App\Support\AppSettings::int('password.lock_minutes') }} minutes</x-slot:foot></x-stat-card></div>
            <div class="col-sm-6 col-xl"><x-stat-card label="Awaiting password setup" icon="icon-hourglass" tone="warning">{{ $stats['pending'] }}<x-slot:foot>Welcome link sent, not used yet</x-slot:foot></x-stat-card></div>
        @endisset
        @isset($stats['signins_today'])
            <div class="col-sm-6 col-xl"><x-stat-card label="Sign-ins today" icon="icon-log-in" tone="income">{{ $stats['signins_today'] }}<x-slot:foot>{{ $stats['failed_today'] }} failed {{ \Illuminate\Support\Str::plural('attempt', $stats['failed_today']) }}</x-slot:foot></x-stat-card></div>
        @endisset
    </div>

    <div class="row g-3">
        @if ($logins !== null)
            <div class="col-xl-6">
                <x-section title="Recent sign-in events" body-class="px-3 py-1">
                    @forelse ($logins as $row)
                        @php $bad = in_array($row->event, ['login_failed', 'password_failed', 'two_factor_failed', 'locked'], true); @endphp
                        <div class="pmm-list-item">
                            <span class="pmm-kpi-icon {{ $bad ? 'tone-expense' : 'tone-muted' }}" aria-hidden="true"><i class="{{ $row->event === 'locked' ? 'icon-lock' : ($bad ? 'icon-circle-x' : 'icon-log-in') }}"></i></span>
                            <div class="pmm-grow"><div class="fw-semibold">{{ \App\Http\Controllers\Account\HistoryController::LOGIN_EVENTS[$row->event][0] ?? \App\View\Display::event($row->event) }}</div><div class="fs-xs text-muted">{{ $row->user_full_name ?? 'Unknown account' }} @if ($row->user_reference)· <span class="ref">{{ $row->user_reference }}</span>@endif</div></div>
                            <span class="fs-xs text-muted text-nowrap">{{ \App\View\Display::dateTime($row->created_at) }}</span>
                        </div>
                    @empty
                        <x-state kind="empty" title="No sign-in events yet">Events appear here as people sign in.</x-state>
                    @endforelse
                </x-section>
                <div class="text-end mt-2"><a href="{{ route('admin.login-history') }}" class="fs-sm">View all sign-in events</a></div>
            </div>
        @endif
        @if ($activity !== null)
            <div class="col-xl-6">
                <x-section title="Recent activity" subtitle="Event names and safe references only" body-class="px-3 py-1">
                    @forelse ($activity as $row)
                        <div class="pmm-list-item">
                            <span class="pmm-kpi-icon tone-primary" aria-hidden="true"><i class="icon-activity"></i></span>
                            <div class="pmm-grow"><div class="fw-semibold">{{ \App\View\Display::event($row->event) }}</div><div class="fs-xs text-muted">{{ $row->user_full_name }} @if ($row->safe_reference)· <span class="ref">{{ $row->safe_reference }}</span>@endif</div></div>
                            <span class="fs-xs text-muted text-nowrap">{{ \App\View\Display::dateTime($row->created_at) }}</span>
                        </div>
                    @empty
                        <x-state kind="empty" title="No activity yet">Account and security events appear here.</x-state>
                    @endforelse
                </x-section>
                <div class="text-end mt-2"><a href="{{ route('admin.activity') }}" class="fs-sm">View all activity</a></div>
            </div>
        @endif
    </div>

    @if ($summary['activity'] !== [] || $summary['logins'] !== [])
        <x-section title="User activity and security, last 7 days" :subtitle="'Since '.\App\View\Display::calendarDate($summary['from']).'. Event counts only, for the accounts you can see.'" class="mt-3">
            <div class="row g-3">
                @foreach (['logins' => ['Sign-in events', 'admin.login-history'], 'activity' => ['Account and security events', 'admin.activity']] as $kind => [$heading, $route])
                    @if ($summary[$kind] !== [])
                        <div class="col-lg-6">
                            <h3 class="pmm-subheading">{{ $heading }}</h3>
                            <table class="pmm-table compact">
                                <caption class="visually-hidden">{{ $heading }}, last 7 days</caption>
                                <thead><tr><th scope="col">Event</th><th scope="col" class="text-end">Count</th></tr></thead>
                                <tbody>
                                    @foreach (array_slice($summary[$kind], 0, 8, true) as $event => $n)
                                        <tr><td><a href="{{ route($route, ['event' => $event, 'from' => $summary['from']]) }}">{{ $kind === 'logins' ? (\App\Http\Controllers\Account\HistoryController::LOGIN_EVENTS[$event][0] ?? \App\View\Display::event($event)) : \App\View\Display::event($event) }}</a></td><td class="text-end">{{ $n }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                @endforeach
            </div>
        </x-section>
    @endif

    @unless ($super)
        <x-section title="Your administrative permissions" subtitle="Granted by the Super Admin. Ask them if you need more." class="mt-3">
            @forelse ($myGrants as $key)
                <span class="pmm-badge badge-primary mono me-1 mb-1">{{ $key }}</span>
            @empty
                <p class="mb-0 text-muted">You have no administrative permissions at the moment.</p>
            @endforelse
        </x-section>
    @endunless
</x-layouts.app>
