{{-- Personal financial dashboard: the dashboard figures arrive in Phase 10, so only the approved unavailable state with links to the modules. --}}
<x-layouts.app title="Dashboard">
    <x-page-header :title="'Welcome, '.\Illuminate\Support\Str::before($user->full_name, ' ')" subtitle="Your private financial workspace. Only you can see it." />
    <x-alert tone="secondary" icon="icon-shield"><strong>Private by design.</strong> No administrator — including the Super Admin — can see the financial records in your workspace.</x-alert>
    <x-section>
        <x-state kind="empty" icon="icon-layout-dashboard" title="Your financial dashboard is on its way">
            Accounts, cards, categories and transactions are ready. Dashboard figures, budgets and the other money features are added in the next phases of the project.
            <x-slot:action><div class="d-flex justify-content-center gap-2 flex-wrap">
                @can('accounts.view')<x-button :href="route('workspace.accounts.index')" variant="default" icon="icon-landmark">Accounts</x-button>@endcan
                @can('transactions.view')<x-button :href="route('workspace.transactions.index')" variant="default" icon="icon-arrow-left-right">Transactions</x-button>@endcan
                <x-button :href="route('settings.profile')" variant="default" icon="icon-user">My profile</x-button>
            </div></x-slot:action>
        </x-state>
    </x-section>
</x-layouts.app>
