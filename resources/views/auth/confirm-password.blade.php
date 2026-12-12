<x-layouts.auth title="Confirm password" :aside="false">
    <h1 class="pmm-auth-title">Confirm your password</h1>
    <p class="text-muted">For your security, enter your password to continue.</p>
    @include('auth._status')
    <form method="POST" action="{{ route('password.confirm') }}" novalidate>
        @csrf
        <x-form.input name="password" type="password" label="Password" :required="true" autocomplete="current-password" autofocus />
        <x-button type="submit" size="lg" class="w-100">Confirm</x-button>
    </form>
</x-layouts.auth>
