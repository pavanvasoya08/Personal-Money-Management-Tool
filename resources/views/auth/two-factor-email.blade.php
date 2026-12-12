{{--
    Email one-time code step of sign-in (R-4, U-3, N-5, N-9). The account is not signed in until the code is
    accepted, so no protected page can be reached from here.
--}}
<x-layouts.auth title="Verify sign-in code">
    <h1 class="pmm-auth-title">{{ $setup ? 'Set up two-step verification' : 'Check your email' }}</h1>
    <p class="text-muted">
        @if ($setup)
            Two-step verification on your account was reset. We sent a 6-digit code to <strong>{{ $maskedEmail }}</strong> to set it up again.
        @else
            We sent a 6-digit code to <strong>{{ $maskedEmail }}</strong>.
        @endif
        It is valid for {{ $validity }} minutes.
    </p>
    @include('auth._status')
    @if ($availableAt)
        <x-alert tone="warning">You have reached the limit of new codes for now. You can request a new code again at <strong>{{ $availableAt }}</strong>.</x-alert>
    @endif
    <form method="POST" action="{{ route('two-factor.email.verify') }}" novalidate>
        @csrf
        <x-form.otp name="code" :length="$length" label="Sign-in code" :disabled="$attemptsLeft === null" />
        @if ($attemptsLeft !== null)
            <p class="fs-xs text-muted mb-3">Wrong attempts left for this code: <strong>{{ $attemptsLeft }}</strong></p>
        @else
            <p class="fs-xs text-muted mb-3">There is no usable code. Request a new one below; your account is not locked.</p>
        @endif
        <x-button type="submit" size="lg" class="w-100" :disabled="$attemptsLeft === null">Verify and continue</x-button>
    </form>
    <div class="d-flex justify-content-between align-items-center mt-3 fs-sm flex-wrap gap-2">
        <form method="POST" action="{{ route('two-factor.email.resend') }}">
            @csrf
            <span class="text-muted">Didn't get it?</span>
            <button type="submit" class="btn btn-link p-0 fs-sm fw-semibold align-baseline" @disabled($resendsLeft === 0)>Send a new code</button>
        </form>
        <span class="text-muted">{{ $resendsLeft > 0 ? $resendsLeft.' '.\Illuminate\Support\Str::plural('resend', $resendsLeft).' left in '.$window.' min' : 'Resend limit reached' }}</span>
    </div>
    <form method="POST" action="{{ route('two-factor.email.cancel') }}" class="mt-3">
        @csrf
        <button type="submit" class="btn btn-sm btn-plain"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to sign in</button>
    </form>
</x-layouts.auth>
