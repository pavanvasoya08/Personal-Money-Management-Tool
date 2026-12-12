{{-- Tabs of the self-service "My account" area. Every tab is the signed-in user's own data only. --}}
@php
    $tabs = [
        ['settings.profile', 'Profile', 'icon-user'],
        ['settings.preferences', 'Preferences', 'icon-sliders-vertical'],
        ['settings.security', 'Password and security', 'icon-shield'],
        ['settings.login-history', 'Login history', 'icon-log-in'],
        ['settings.activity', 'My activity', 'icon-activity'],
    ];
@endphp
<ul class="nav nav-tabs mb-3" aria-label="My account">
    @foreach ($tabs as [$route, $label, $icon])
        @php $active = request()->routeIs($route); @endphp
        <li class="nav-item">
            <a @class(['nav-link', 'active' => $active]) @if ($active) aria-current="page" @endif href="{{ route($route) }}"><i class="{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>
        </li>
    @endforeach
</ul>
