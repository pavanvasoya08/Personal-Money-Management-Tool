{{-- The one common sign-in page for the Super Admin, Admins and Regular Users (A1-05). No sign-up. --}}
<x-layouts.auth title="Sign in">
    <h1 class="pmm-auth-title">Welcome back</h1>
    <p class="text-muted">Sign in with the email address your administrator registered.</p>
    @include('auth._status')
    <form method="POST" action="{{ route('login') }}" novalidate class="mt-3">
        @csrf
        <x-form.input name="email" type="email" label="Email" :required="true" autocomplete="username" autofocus />
        <x-form.input name="password" type="password" label="Password" :required="true" autocomplete="current-password" />
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <x-form.check name="remember" label="Keep me signed in on this device" :checked="(bool) old('remember')" />
            <a href="{{ route('password.request') }}" class="fs-sm fw-medium">Forgot password?</a>
        </div>
        <x-button type="submit" size="lg" class="w-100" data-loading-text="Signing in…">Sign in</x-button>
    </form>
    <p class="fs-sm text-muted mt-4 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Accounts are created by the Super Admin. There is no public sign-up.</p>
</x-layouts.auth>
