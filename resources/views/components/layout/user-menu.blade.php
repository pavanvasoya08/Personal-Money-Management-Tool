{{-- Account menu. Links appear only for routes that exist; sign-out is a POST form (CSRF protected). --}}
@props(['account'])
<div class="dropdown">
    <button class="btn btn-plain d-flex align-items-center gap-2 px-1" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Account menu for {{ $account['name'] }}">
        <x-avatar :name="$account['name']" :photo="$account['photo'] ?? null" />
    </button>
    <ul class="dropdown-menu dropdown-menu-end" style="min-width:240px">
        <li class="px-3 py-2 d-flex align-items-center gap-2">
            <x-avatar :name="$account['name']" :photo="$account['photo'] ?? null" />
            <div class="min-w-0">
                <div class="fw-semibold">{{ $account['name'] }}</div>
                <div class="fs-xs text-muted text-truncate">{{ $account['email'] }}</div>
                <div class="fs-xs text-muted">{{ $account['type_label'] }}</div>
            </div>
        </li>
        @foreach ($account['links'] ?? [] as $link)
            @if ($loop->first)<li><hr class="dropdown-divider"></li>@endif
            <li><a class="dropdown-item" href="{{ $link['href'] }}"><i class="{{ $link['icon'] }}" aria-hidden="true"></i>{{ $link['label'] }}</a></li>
        @endforeach
        @if (! empty($account['logout_url']))
            <li><hr class="dropdown-divider"></li>
            <li>
                <form method="POST" action="{{ $account['logout_url'] }}">
                    @csrf
                    <button type="submit" class="dropdown-item text-danger"><i class="icon-log-out" aria-hidden="true"></i>Sign out</button>
                </form>
            </li>
        @endif
    </ul>
</div>
