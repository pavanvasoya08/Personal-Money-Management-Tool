{{-- My Profile: the signed-in user's own details (MRD Part 22). Email and mobile change through verification (D-01). --}}
<x-layouts.app title="My profile">
    <x-page-header title="My account" subtitle="Your details and how the app works for you." />
    <x-account.tabs />
    <div class="row g-3">
        <div class="col-xl-4">
            <x-section>
                <div class="text-center py-2">
                    @if ($user->profile_photo_path)
                        <img src="{{ \App\View\AccountSummary::photoUrl($user) }}" alt="Profile photo of {{ $user->full_name }}" class="rounded-circle object-fit-cover" width="96" height="96">
                    @else
                        <x-avatar :name="$user->full_name" size="xl" />
                    @endif
                    <div class="fw-semibold fs-md mt-3">{{ $user->full_name }}</div>
                    <div class="text-muted fs-sm">{{ $user->email }}</div>
                    <div class="mt-2 d-flex justify-content-center gap-2 flex-wrap">
                        <x-badge :tone="$user->isRegularUser() ? 'neutral' : 'primary'" icon="icon-id-card">{{ $user->user_type->label() }}</x-badge>
                        <span class="ref">{{ $user->reference }}</span>
                    </div>
                </div>
                <form method="POST" action="{{ route('settings.photo.update') }}" enctype="multipart/form-data" class="mt-3">
                    @csrf
                    <label class="btn btn-default btn-sm w-100 mb-2" for="photo"><i class="icon-camera" aria-hidden="true"></i>{{ $user->profile_photo_path ? 'Change photo' : 'Add photo' }}</label>
                    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="visually-hidden" aria-describedby="photo-help" data-submit-on-change>
                    <p id="photo-help" class="fs-xs text-muted mb-0 text-center">JPG, PNG or WebP, up to {{ intdiv((int) config('pmm.auth.photo_max_kb'), 1024) }} MB. Only you and permitted administrators see it.</p>
                    <x-form.error name="photo" />
                </form>
                @if ($user->profile_photo_path)
                    <form method="POST" action="{{ route('settings.photo.destroy') }}" class="text-center mt-2">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-plain btn-sm text-danger">Remove photo</button>
                    </form>
                @endif
            </x-section>
        </div>
        <div class="col-xl-8">
            <form method="POST" action="{{ route('settings.profile.update') }}" novalidate>
                @csrf @method('PUT')
                <x-section title="Personal details">
                    <div class="row g-3">
                        <x-form.input name="full_name" label="Full name" :value="$user->full_name" :required="true" col="col-sm-6" autocomplete="name" />
                        <x-form.input name="date_of_birth" type="date" label="Date of birth" :value="$user->date_of_birth?->format('Y-m-d')" col="col-sm-6" help="Optional." />
                        <x-form.select name="gender" label="Gender" :options="$genders" :value="$user->gender" placeholder="Not specified" col="col-sm-6" />
                        <x-form.input name="country" label="Country" :value="$user->country" col="col-sm-6" autocomplete="country-name" />
                        <x-form.input name="address_line" label="Address" :value="$user->address_line" col="col-12" autocomplete="street-address" />
                        <x-form.input name="city" label="City" :value="$user->city" col="col-sm-6" autocomplete="address-level2" />
                        <x-form.input name="state" label="State" :value="$user->state" col="col-sm-6" autocomplete="address-level1" />
                    </div>
                    <x-slot:footer>
                        <div class="d-flex justify-content-end">
                            <x-button type="submit" icon="icon-check">Save changes</x-button>
                        </div>
                    </x-slot:footer>
                </x-section>
            </form>

            <div class="row g-3 mt-1">
                <div class="col-lg-6">
                    <x-section title="Sign-in email" subtitle="The new address must confirm the change.">
                        <p class="fs-sm mb-2">Current: <strong>{{ $user->email }}</strong></p>
                        @if ($pendingEmail)
                            <x-alert tone="info">Waiting for confirmation from {{ \App\Support\Mask::email($pendingEmail) }}.</x-alert>
                        @endif
                        @php $emailErrors = $errors->getBag('email'); @endphp
                        <x-button variant="default" icon="icon-pencil" data-bs-toggle="collapse" data-bs-target="#change-email" aria-expanded="{{ $emailErrors->any() ? 'true' : 'false' }}" aria-controls="change-email">Change email</x-button>
                        <div @class(['collapse', 'show' => $emailErrors->any()]) id="change-email">
                            <form method="POST" action="{{ route('settings.email.request') }}" novalidate autocomplete="off" class="mt-3">
                                @csrf
                                <x-form.input name="new_email" type="email" label="New email address" :required="true" autocomplete="off" />
                                <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" id="email-current-password" />
                                @foreach ($emailErrors->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                                <x-button type="submit" icon="icon-mail">Send confirmation link</x-button>
                            </form>
                        </div>
                    </x-section>
                </div>
                <div class="col-lg-6">
                    <x-section title="Mobile number" subtitle="Your registered email must confirm the change.">
                        <p class="fs-sm mb-2">Current: <strong>{{ $user->mobile ?: 'Not set' }}</strong></p>
                        @if ($pendingMobile)
                            <x-alert tone="info">Waiting for confirmation of {{ \App\Support\Mask::mobile($pendingMobile) }} from your email.</x-alert>
                        @endif
                        @php $mobileErrors = $errors->getBag('mobile'); @endphp
                        <x-button variant="default" icon="icon-pencil" data-bs-toggle="collapse" data-bs-target="#change-mobile" aria-expanded="{{ $mobileErrors->any() ? 'true' : 'false' }}" aria-controls="change-mobile">{{ $user->mobile ? 'Change mobile number' : 'Add mobile number' }}</x-button>
                        <div @class(['collapse', 'show' => $mobileErrors->any()]) id="change-mobile">
                            <form method="POST" action="{{ route('settings.mobile.request') }}" novalidate autocomplete="off" class="mt-3">
                                @csrf
                                <x-form.input name="new_mobile" type="tel" label="New mobile number" :required="true" placeholder="+91 98200 12345" autocomplete="off" inputmode="tel" />
                                <x-form.input name="current_password" type="password" label="Current password" :required="true" autocomplete="current-password" id="mobile-current-password" />
                                @foreach ($mobileErrors->all() as $message)<div class="text-danger fs-sm mb-2" role="alert">{{ $message }}</div>@endforeach
                                <x-button type="submit" icon="icon-smartphone">Send confirmation link</x-button>
                            </form>
                        </div>
                    </x-section>
                </div>
            </div>
            <p class="fs-xs text-muted mt-3 mb-0"><i class="icon-lock me-1" aria-hidden="true"></i>Your role, permissions, account type and status are managed by the Super Admin. Currency is Indian Rupee (₹) only.</p>
        </div>
    </div>
</x-layouts.app>
