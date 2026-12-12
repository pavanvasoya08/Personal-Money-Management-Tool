{{-- Account activation from the welcome email: the user sets their own first password (Super Admin never does). --}}
<x-layouts.auth title="Set your password">
    <h1 class="pmm-auth-title">Welcome! Set your password</h1>
    <p class="text-muted">Your administrator created your account. Set a password to finish setting it up. This link came in your welcome email.</p>
    @include('auth._status')
    <form method="POST" action="{{ route('password.setup.store') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" type="email" label="Email" :required="true" :value="$email" autocomplete="username" readonly />
        @include('auth._new-password')
        <x-button type="submit" size="lg" class="w-100">Set password and continue</x-button>
    </form>
    <p class="text-center fs-sm mt-3"><a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to sign in</a></p>
</x-layouts.auth>
