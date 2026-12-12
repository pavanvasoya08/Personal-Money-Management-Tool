{{-- Result of a self-service email or mobile confirmation link (D-01). --}}
<x-layouts.auth :title="$title">
    <div @class(['pmm-state-icon', 'tone-income' => $ok, 'tone-warning' => ! $ok]) style="margin:1.5rem 0 1rem"><i class="bi {{ $ok ? 'bi-check2-circle' : 'bi-exclamation-triangle' }}" aria-hidden="true"></i></div>
    <h1 class="pmm-auth-title mt-0">{{ $title }}</h1>
    <p class="text-muted">{{ $message }}</p>
    <x-button :href="auth()->check() ? route('settings.profile') : route('login')" size="lg" class="w-100">{{ auth()->check() ? 'Back to my profile' : 'Sign in' }}</x-button>
</x-layouts.auth>
