{{--
    Application shell: left sidebar, top header, full-width content area (no fixed-width container),
    collapsible sidebar on desktop and an off-canvas drawer on mobile and tablet.

    Navigation comes from App\View\Navigation (route- and permission-aware): an item appears only when its
    route exists and the signed-in user holds its permission. Pass :navigation only for isolated previews.
--}}
@props([
    'title' => null,
    'workspace' => 'personal',
    'navigation' => null,
    'account' => null,
])
@php
    $account ??= \App\View\AccountSummary::for(auth()->user());
    $navigation ??= \App\View\Navigation::for(auth()->user(), $workspace);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ config('pmm.theme_color') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('pmm.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{ $head ?? '' }}
</head>
<body>
    <a href="#pmm-main" class="visually-hidden-focusable">Skip to main content</a>
    {{ $banner ?? '' }}
    <div class="pmm-app" id="pmm-app" data-app-shell>
        <x-layout.sidebar :sections="$navigation['sections']" :workspace="$workspace" :home="$navigation['home']" :switcher="$navigation['switcher']" />
        <div class="pmm-sidebar-scrim" data-close-sidebar></div>
        <div class="pmm-main">
            <x-layout.header :account="$account" :search="$navigation['search']" :help="$navigation['help']" :quick-add="$workspace === 'personal'">
                {{ $headerActions ?? '' }}
            </x-layout.header>
            <main class="pmm-content" id="pmm-main" tabindex="-1">
                {{-- A rule that stopped a change to a whole record (delete blocked, restore waiting…), from any page. --}}
                @if ($errors->has('record'))
                    <x-alert tone="danger" icon="icon-octagon-alert">{{ $errors->first('record') }}</x-alert>
                @endif
                {{ $slot }}
            </main>
            <x-layout.footer />
        </div>
        <x-layout.bottom-nav :workspace="$workspace === 'admin' ? 'admin' : 'personal'" />
    </div>
    {{ $drawers ?? '' }}
    @stack('modals')
    <x-toast-stack />
</body>
</html>
