<x-layouts.auth title="Reset password">
    <h1 class="pmm-auth-title">Set a new password</h1>
    <p class="text-muted">Choose a new password for your account. Every device will be signed out.</p>
    @include('auth._status')
    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-form.input name="email" type="email" label="Email" :required="true" :value="$request->query('email')" autocomplete="username" readonly />
        @include('auth._new-password')
        <x-button type="submit" size="lg" class="w-100">Save new password</x-button>
    </form>
    <p class="text-center fs-sm mt-3"><a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to sign in</a></p>
</x-layouts.auth>
