<x-layouts.auth :title="$kind === 'email' ? 'Confirm email address' : 'Confirm mobile number'">
    <h1 class="pmm-auth-title">{{ $kind === 'email' ? 'Confirm your new email address' : 'Confirm your new mobile number' }}</h1>
    <p class="text-muted">{{ $kind === 'email' ? 'Select Confirm to make this address your sign-in email.' : 'Select Confirm to put the new mobile number on your account.' }}</p>
    <form method="POST" action="{{ $action }}">
        @csrf
        <x-button type="submit" size="lg" class="w-100">Confirm</x-button>
    </form>
    <p class="text-center fs-sm mt-3"><a href="{{ route('login') }}">Cancel</a></p>
</x-layouts.auth>
