{{--
    Phone tab bar (owner-picked design direction C; shown below 576px only): Home, Transactions, Add, Bills and
    More (opens the side menu). Each item appears only with its permission and route, like the side menu.
--}}
@props(['workspace' => 'personal'])
@php
    $u = auth()->user();
    $tab = fn (string $route, ?string $permission) => \Illuminate\Support\Facades\Route::has($route) && ($permission === null || $u?->can($permission));
    $is = fn (string ...$patterns) => request()->routeIs(...$patterns);
@endphp
@if ($u && $workspace === 'admin')
    {{-- Administration on phones: dashboard, users, activity and the side menu. --}}
    <nav class="pmm-bottom-nav pmm-bottom-nav-4" aria-label="Quick navigation">
        @if ($tab('admin.dashboard', null))
            <a href="{{ route('admin.dashboard') }}" @class(['is-active' => $is('admin.dashboard')]) @if ($is('admin.dashboard')) aria-current="page" @endif><i class="icon-gauge" aria-hidden="true"></i><span>Dashboard</span></a>
        @endif
        @if ($tab('admin.users.index', 'admin.users.view'))
            <a href="{{ route('admin.users.index') }}" @class(['is-active' => $is('admin.users.*')]) @if ($is('admin.users.*')) aria-current="page" @endif><i class="icon-users" aria-hidden="true"></i><span>Users</span></a>
        @endif
        @if ($tab('admin.activity', 'admin.activity.view'))
            <a href="{{ route('admin.activity') }}" @class(['is-active' => $is('admin.activity')]) @if ($is('admin.activity')) aria-current="page" @endif><i class="icon-activity" aria-hidden="true"></i><span>Activity</span></a>
        @endif
        <button type="button" data-open-sidebar><i class="icon-menu" aria-hidden="true"></i><span>More</span></button>
    </nav>
@elseif ($u)
    <nav class="pmm-bottom-nav" aria-label="Quick navigation">
        @if ($tab('workspace.dashboard', 'dashboard.view'))
            <a href="{{ route('workspace.dashboard') }}" @class(['is-active' => $is('workspace.dashboard')]) @if ($is('workspace.dashboard')) aria-current="page" @endif><i class="icon-house" aria-hidden="true"></i><span>Home</span></a>
        @endif
        @if ($tab('workspace.transactions.index', 'transactions.view'))
            <a href="{{ route('workspace.transactions.index') }}" @class(['is-active' => $is('workspace.transactions.*')]) @if ($is('workspace.transactions.*')) aria-current="page" @endif><i class="icon-arrow-left-right" aria-hidden="true"></i><span>Transactions</span></a>
        @endif
        @if ($tab('workspace.transactions.create', 'transactions.create'))
            <div class="dropup pmm-bottom-add">
                <button type="button" class="pmm-bottom-add-btn" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Add a transaction"><i class="icon-plus" aria-hidden="true"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><a class="dropdown-item" href="{{ route('workspace.transactions.create', ['type' => 'expense']) }}"><i class="icon-trending-down me-2" aria-hidden="true"></i>Expense</a></li>
                    <li><a class="dropdown-item" href="{{ route('workspace.transactions.create', ['type' => 'income']) }}"><i class="icon-trending-up me-2" aria-hidden="true"></i>Income</a></li>
                    <li><a class="dropdown-item" href="{{ route('workspace.transactions.create', ['type' => 'transfer']) }}"><i class="icon-arrow-left-right me-2" aria-hidden="true"></i>Transfer</a></li>
                </ul>
            </div>
        @endif
        @if ($tab('workspace.reminders.index', 'reminders.view'))
            <a href="{{ route('workspace.reminders.index') }}" @class(['is-active' => $is('workspace.reminders.*')]) @if ($is('workspace.reminders.*')) aria-current="page" @endif><i class="icon-bell" aria-hidden="true"></i><span>Bills</span></a>
        @endif
        <button type="button" data-open-sidebar><i class="icon-menu" aria-hidden="true"></i><span>More</span></button>
    </nav>
@endif
