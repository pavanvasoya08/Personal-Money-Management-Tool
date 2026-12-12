{{-- Password and security (Matrix 28): password change, two-step verification by email code, signed-in devices. --}}
<x-layouts.app title="Password and security">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <div class="row g-3">
        <div class="col-xl-6">
            <x-section title="Change password">
                @if (session('status') === 'password-updated')
                    <x-alert tone="success">Password updated. Your other devices were signed out.</x-alert>
                @endif
                @php $pw = $errors->getBag('updatePassword'); @endphp
                <form method="POST" action="{{ route('user-password.update') }}" novalidate>
                    @csrf @method('PUT')
                    <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" />
                    @include('auth._new-password')
                    @foreach ($pw->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                    <x-button type="submit">Update password</x-button>
                </form>
            </x-section>

            <x-section title="Two-step verification" class="mt-3">
                @php $tf = $errors->getBag('twoFactor'); $off = $errors->getBag('twoFactorOff'); @endphp
                <div class="d-flex gap-3 align-items-start mb-3">
                    <span class="pmm-kpi-icon {{ $user->usesTwoFactor() ? 'tone-income' : 'tone-muted' }}" aria-hidden="true"><i class="bi bi-envelope-check"></i></span>
                    <div class="pmm-grow">
                        <div class="fw-semibold">Email code at sign-in
                            @if ($user->usesTwoFactor())<x-status-badge status="active" label="On" />@else<x-status-badge status="inactive" label="Off" />@endif
                        </div>
                        <p class="fs-sm text-muted mb-0">When it is on, every sign-in also asks for a 6-digit code sent to {{ \App\Support\Mask::email($user->email) }}. Codes are valid for {{ \App\Support\AppSettings::int('otp.validity_minutes') }} minutes.</p>
                    </div>
                </div>
                @if ($user->usesTwoFactor())
                    <form method="POST" action="{{ route('settings.two-factor.disable') }}" novalidate>
                        @csrf @method('DELETE')
                        <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" id="tf-off-password" help="Needed to turn two-step verification off." />
                        @foreach ($off->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                        <x-button type="submit" variant="outline-danger" icon="bi-shield-x">Turn off</x-button>
                    </form>
                @elseif ($setupStarted)
                    <form method="POST" action="{{ route('settings.two-factor.confirm') }}" novalidate>
                        @csrf
                        <x-form.otp name="code" :length="$otpLength" label="Code from your email" :disabled="$attemptsLeft === null" />
                        @foreach ($tf->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                        <x-button type="submit" icon="bi-check2" :disabled="$attemptsLeft === null">Confirm and turn on</x-button>
                    </form>
                    <form method="POST" action="{{ route('settings.two-factor.start') }}" class="mt-2">
                        @csrf
                        <button type="submit" class="btn btn-link p-0 fs-sm">Send a new code</button>
                    </form>
                @else
                    @foreach ($tf->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                    <form method="POST" action="{{ route('settings.two-factor.start') }}">
                        @csrf
                        <x-button type="submit" icon="bi-shield-check">Turn on</x-button>
                    </form>
                @endif
            </x-section>
        </div>

        <div class="col-xl-6">
            <x-section title="Signed-in devices" subtitle="Sign out of any device you do not recognise." body-class="px-3 py-1">
                @error('session')<x-alert tone="warning">{{ $message }}</x-alert>@enderror
                @forelse ($sessions as $session)
                    <div class="pmm-list-item">
                        <i class="bi {{ $session['mobile'] ? 'bi-phone' : 'bi-laptop' }} fs-4 text-muted" aria-hidden="true"></i>
                        <div class="pmm-grow">
                            <div class="fw-semibold">{{ $session['device'] }} @if ($session['current'])<x-badge tone="success">This device</x-badge>@endif</div>
                            <div class="fs-xs text-muted">{{ $session['ip'] ?? '—' }} · last active {{ $session['last'] }}</div>
                        </div>
                        @unless ($session['current'])
                            <form method="POST" action="{{ route('settings.sessions.destroy', $session['key']) }}">
                                @csrf @method('DELETE')
                                <x-button type="submit" size="sm" variant="default">Sign out</x-button>
                            </form>
                        @endunless
                    </div>
                @empty
                    <x-state kind="empty" title="No active sessions">Sessions appear here when you sign in.</x-state>
                @endforelse
            </x-section>
            @if ($sessions->count() > 1)
                <x-section title="Sign out all other devices" class="mt-3">
                    <form method="POST" action="{{ route('settings.sessions.destroy-others') }}" novalidate>
                        @csrf @method('DELETE')
                        <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" id="sessions-password" />
                        @foreach ($errors->getBag('sessions')->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                        <x-button type="submit" variant="outline-danger" icon="bi-box-arrow-right">Sign out other devices</x-button>
                    </form>
                </x-section>
            @endif
        </div>
    </div>
</x-layouts.app>
