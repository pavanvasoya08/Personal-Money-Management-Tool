{{-- Accounts area tabs (prototype: Accounts / Bank institutions). --}}
<ul class="nav nav-tabs mb-3" aria-label="Accounts">
    @foreach ([['workspace.accounts.index', 'Accounts', 'bi-wallet2', 'workspace.accounts.*'], ['workspace.banks.index', 'Banks', 'bi-bank', 'workspace.banks.*']] as [$route, $label, $icon, $pattern])
        @php $active = request()->routeIs($pattern); @endphp
        <li class="nav-item"><a @class(['nav-link', 'active' => $active]) @if ($active) aria-current="page" @endif href="{{ route($route) }}"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a></li>
    @endforeach
</ul>
