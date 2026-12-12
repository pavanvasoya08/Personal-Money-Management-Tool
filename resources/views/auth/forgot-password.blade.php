<x-layouts.auth title="Forgot password">
    <h1 class="pmm-auth-title">Forgot password?</h1>
    <p class="text-muted">Enter your registered email. If it matches an account, we will send a reset link valid for {{ config('auth.passwords.users.expire') }} minutes.</p>
    @include('auth._status')
    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <x-form.input name="email" type="email" label="Email" :required="true" placeholder="you@example.com" autocomplete="email" autofocus />
        <x-button type="submit" size="lg" class="w-100">Send reset link</x-button>
    </form>
    <p class="text-center fs-sm mt-3"><a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to sign in</a></p>
</x-layouts.auth>
