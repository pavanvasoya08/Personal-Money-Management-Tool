{{-- Start page while the application foundation is in place. Sign-in arrives with the authentication phase. --}}
<x-layouts.auth title="Welcome">
    <h1 class="pmm-auth-title">{{ config('pmm.name') }}</h1>
    <p class="text-muted">Your private, multi-account personal finance workspace.</p>
    <x-alert tone="info">Sign-in is not available yet. Accounts are created by the Super Admin; there is no public sign-up.</x-alert>
</x-layouts.auth>
