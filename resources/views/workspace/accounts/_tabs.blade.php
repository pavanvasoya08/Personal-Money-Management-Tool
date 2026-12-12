{{-- Accounts area tabs (prototype: Accounts / Bank institutions). --}}
<ul class="nav nav-tabs mb-3" aria-label="Accounts">
    @foreach ([['workspace.accounts.index', 'Accounts', 'icon-wallet', 'workspace.accounts.*'], ['workspace.banks.index', 'Banks', 'icon-landmark', 'workspace.banks.*']] as [$route, $label, $icon, $pattern])
        @php $active = request()->routeIs($pattern); @endphp
        <li class="nav-item"><a @class(['nav-link', 'active' => $active]) @if ($active) aria-current="page" @endif href="{{ route($route) }}"><i class="{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a></li>
    @endforeach
</ul>
