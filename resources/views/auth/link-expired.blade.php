<x-layouts.auth title="Link expired">
    <div class="pmm-state-icon tone-warning" style="margin:1.5rem 0 1rem"><i class="bi bi-hourglass-bottom" aria-hidden="true"></i></div>
    <h1 class="pmm-auth-title mt-0">{{ $title ?? 'This link has expired' }}</h1>
    <p class="text-muted">{{ $message ?? 'Password links work once and only for a limited time. Request a new link to continue.' }}</p>
    @if ($showRequest ?? true)
        <x-button :href="route('password.request')" size="lg" class="w-100">Request a new link</x-button>
    @endif
    <p class="text-center fs-sm mt-3"><a href="{{ route('login') }}">Back to sign in</a></p>
</x-layouts.auth>
