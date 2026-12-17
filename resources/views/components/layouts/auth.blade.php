{{--
    Sign-in layout, as on the owner-approved design canvas: a blue panel on the left (brand and one line about the
    app) and the form on the right; on phones only the form, with the brand above it. No public registration.
--}}
@props(['title' => null, 'aside' => true])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ config('pmm.theme_color') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
    <link rel="icon" href="{{ asset('icons/icon-192.png') }}" type="image/png">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('pmm.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#pmm-auth-main" class="visually-hidden-focusable">Skip to content</a>
    <div @class(['pmm-auth', 'no-aside' => ! $aside])>
        @if ($aside)
            <aside class="pmm-auth-aside" aria-hidden="true">
                <div class="pmm-auth-brand"><span class="pmm-brand-mark">₹</span>{{ config('pmm.name') }}</div>
                <div>
                    <p class="pmm-auth-headline">All your money,<br>in one calm place.</p>
                    <p class="pmm-auth-lead">Accounts, cards, bills and goals — kept private to you.</p>
                </div>
                <div class="pmm-auth-foot">© {{ now()->year }} {{ config('pmm.name') }}</div>
            </aside>
        @endif
        <main class="pmm-auth-panel" id="pmm-auth-main" tabindex="-1">
            <div class="pmm-auth-form">
                <div @class(['pmm-auth-brand', 'is-form', 'd-lg-none' => $aside])><span class="pmm-brand-mark" aria-hidden="true">₹</span>{{ config('pmm.name') }}</div>
                {{ $slot }}
            </div>
        </main>
    </div>
    <x-toast-stack />
</body>
</html>
