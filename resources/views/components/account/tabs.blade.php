{{-- Tabs of the self-service "My account" area. Every tab is the signed-in user's own data only. --}}
@php
    $tabs = [
        ['settings.profile', 'Profile', 'bi-person'],
        ['settings.preferences', 'Preferences', 'bi-sliders2'],
        ['settings.security', 'Password and security', 'bi-shield-lock'],
        ['settings.login-history', 'Login history', 'bi-box-arrow-in-right'],
        ['settings.activity', 'My activity', 'bi-activity'],
    ];
@endphp
<ul class="nav nav-tabs mb-3" aria-label="My account">
    @foreach ($tabs as [$route, $label, $icon])
        @php $active = request()->routeIs($route); @endphp
        <li class="nav-item">
            <a @class(['nav-link', 'active' => $active]) @if ($active) aria-current="page" @endif href="{{ route($route) }}"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>
        </li>
    @endforeach
</ul>
