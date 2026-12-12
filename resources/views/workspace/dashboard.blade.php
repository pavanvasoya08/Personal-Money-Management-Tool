{{-- Personal financial dashboard: financial modules arrive in later phases, so only the approved unavailable state. --}}
<x-layouts.app title="Dashboard">
    <x-page-header :title="'Welcome, '.\Illuminate\Support\Str::before($user->full_name, ' ')" subtitle="Your private financial workspace. Only you can see it." />
    <x-alert tone="secondary" icon="bi-shield-lock"><strong>Private by design.</strong> No administrator — including the Super Admin — can see the financial records in your workspace.</x-alert>
    <x-section>
        <x-state kind="empty" icon="bi-grid-1x2" title="Your financial dashboard is on its way">
            Accounts, transactions, budgets and the other money features are added in the next phases of the project. Until then you can manage your profile, preferences and security.
            <x-slot:action><div class="d-flex justify-content-center gap-2 flex-wrap">
                <x-button :href="route('settings.profile')" variant="default" icon="bi-person">My profile</x-button>
                <x-button :href="route('settings.security')" variant="default" icon="bi-shield-lock">Password and security</x-button>
            </div></x-slot:action>
        </x-state>
    </x-section>
</x-layouts.app>
