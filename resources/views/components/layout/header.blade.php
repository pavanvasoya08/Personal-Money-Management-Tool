{{-- Top header: sidebar toggle, optional global search (own records only), actions slot, notifications, help, account menu. --}}
@props(['account' => null, 'search' => null, 'help' => null])
<header class="pmm-header">
    <button class="btn btn-plain btn-icon" type="button" data-toggle-sidebar aria-controls="pmm-sidebar" aria-expanded="true" aria-label="Toggle navigation">
        <i class="icon-menu fs-4" aria-hidden="true"></i>
    </button>
    @if ($search)
        <form class="pmm-search-trigger d-none d-md-block position-relative" role="search" method="GET" action="{{ $search }}">
            <i class="icon-search position-absolute top-50 translate-middle-y text-muted" style="left:.8rem" aria-hidden="true"></i>
            <label class="visually-hidden" for="pmm-global-search">Search my records</label>
            <input id="pmm-global-search" type="search" name="q" maxlength="100" value="{{ request()->routeIs('workspace.search') ? request('q') : '' }}" class="form-control" style="padding-left:2.3rem" placeholder="Search transactions, accounts, notes…">
        </form>
    @endif
    <div class="ms-auto d-flex align-items-center gap-1">
        @if ($search)
            <a href="{{ $search }}" class="btn btn-plain btn-icon d-lg-none" aria-label="Search"><i class="icon-search fs-5" aria-hidden="true"></i></a>
        @endif
        {{ $slot }}
        @if ($account)
            <x-layout.notifications :count="$account['unread_notifications'] ?? 0" :href="$account['notifications_url'] ?? null" />
        @endif
        @if ($help)
            <a href="{{ $help }}" class="btn btn-plain btn-icon d-none d-sm-inline-flex" aria-label="Help"><i class="icon-circle-help fs-5" aria-hidden="true"></i></a>
        @endif
        @if ($account)
            <x-layout.user-menu :account="$account" />
        @endif
    </div>
</header>
