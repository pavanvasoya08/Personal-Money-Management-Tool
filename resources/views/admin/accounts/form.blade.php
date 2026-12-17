{{--
    Create or edit a user / Admin account (Super Admin only). Common profile details only (I-7); no
    password field — the user sets their own from the welcome email. Email and mobile changes made here are
    saved directly and the user is informed (U-10, N-3).
--}}
@php
    $regular = $type === 'regular';
    $routes = $regular ? 'admin.users' : 'admin.admins';
    $title = $account ? 'Edit '.$account->full_name : ($regular ? 'Create User' : 'Create Admin');
@endphp
<x-layouts.app :title="$title" workspace="admin">
    <x-page-header :title="$title"
        :breadcrumbs="[['label' => $regular ? 'Users' : 'Admin accounts', 'href' => route($routes.'.index')], ['label' => $account?->reference ?? 'New']]" />
    <form method="POST" action="{{ $account ? route($routes.'.update', $account->reference) : route($routes.'.store') }}" novalidate>
        @csrf
        @if ($account) @method('PUT') @endif
        @if ($errors->any())<x-alert tone="danger">Please fix the highlighted fields.</x-alert>@endif
        <div class="row g-3">
            <div class="col-xl-8">
                <x-section title="Account details">
                    <div class="row g-3">
                        <x-form.input name="full_name" label="Full name" :value="$account?->full_name" :required="true" col="col-sm-6" />
                        <x-form.input name="email" type="email" label="Email" :value="$account?->email" :required="true" col="col-sm-6" />
                        <x-form.input name="mobile" type="tel" label="Mobile" :value="$account?->mobile" col="col-sm-6" placeholder="+91 98200 12345" />
                        @if ($regular && ! $account && $roles->isNotEmpty())
                            <x-form.select name="role_id" label="Role" :options="$roles->all()" :value="$roles->search('User') ?: null" placeholder="User" col="col-sm-6" />
                        @elseif (! $account && $roles->isNotEmpty())
                            {{-- Admins (17 Dec 2026): a custom role for Admins decides whether they also manage their own finances. --}}
                            <x-form.select name="role_id" label="Role" :options="$roles->all()" :value="$roles->search('Admin') ?: null" :placeholder="null" col="col-sm-6"
                                help="The workspace modules this Admin gets. Administration permissions are set per Admin after saving." />
                        @elseif ($roles->isNotEmpty())
                            <x-form.select name="role_id" label="Role" :options="$roles->all()" :value="$account->role_id" :placeholder="null" col="col-sm-6" />
                        @endif
                        <x-form.input name="date_of_birth" type="date" label="Date of birth" :value="$account?->date_of_birth?->format('Y-m-d')" col="col-sm-6" />
                        <x-form.select name="gender" label="Gender" :options="$genders" :value="$account?->gender" placeholder="Not specified" col="col-sm-6" />
                        <x-form.input name="address_line" label="Address" :value="$account?->address_line" col="col-12" />
                        <x-form.input name="city" label="City" :value="$account?->city" col="col-sm-4" />
                        <x-form.input name="state" label="State" :value="$account?->state" col="col-sm-4" />
                        <x-form.input name="country" label="Country" :value="$account?->country" col="col-sm-4" />
                    </div>
                </x-section>
            </div>
            <div class="col-xl-4">
                @unless ($account)
                    <x-section title="Access">
                        <input type="hidden" name="status" value="inactive">
                        <x-form.check name="status" label="Account is active" type="switch" value="active" :checked="old('status', 'active') === 'active'" />
                        <input type="hidden" name="send_welcome" value="0">
                        <x-form.check name="send_welcome" label="Send welcome email now" type="switch" :checked="(bool) old('send_welcome', true)" />
                        @unless ($regular)
                            <x-alert tone="info" class="mt-3 mb-0">New admins start with the default permissions: view the Users list, profiles and status, login history and activity logs. You can change them afterwards.</x-alert>
                        @endunless
                    </x-section>
                @else
                    @include('admin._privacy')
                @endunless
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$account ? route($routes.'.show', $account->reference) : route($routes.'.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $account ? 'Save changes' : ($regular ? 'Create user' : 'Create admin') }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
