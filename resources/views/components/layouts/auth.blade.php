{{--
    Authentication layout foundation (one common sign-in page; no public registration). The sign-in,
    one-time-code and password screens themselves are built in the authentication phase.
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
    <div class="pmm-auth">
        <main class="pmm-auth-panel" id="pmm-auth-main" tabindex="-1">
            <div class="pmm-auth-form">
                <div class="d-flex align-items-center gap-2 fw-bold fs-5">
                    <span class="pmm-brand-mark" aria-hidden="true"><i class="icon-wallet"></i></span>{{ config('pmm.name') }}
                </div>
                {{ $slot }}
            </div>
        </main>
        @if ($aside)
            <aside class="pmm-auth-aside" aria-hidden="true">
                <h2 class="fw-bold" style="max-width:420px">Your money, private by design.</h2>
                <p class="mb-0" style="max-width:420px;opacity:.9">Every account has its own private workspace. Administrators manage accounts and security — never your financial records.</p>
            </aside>
        @endif
    </div>
    <x-toast-stack />
</body>
</html>
