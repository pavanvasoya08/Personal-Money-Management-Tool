{{--
    Add or edit a bank or cash account. The type cannot change after creation. Only the last four digits of an
    account number are kept — never the full number, banking passwords or credentials.
--}}
@php
    $editing = $account !== null;
    $bank = $type === 'bank';
    $title = $editing ? 'Edit '.$account->name : ($bank ? 'Add bank account' : 'Add cash account');
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Accounts', 'href' => route('workspace.accounts.index')], $editing ? ['label' => $account->name, 'href' => route('workspace.accounts.show', $account->reference)] : null, ['label' => $editing ? 'Edit' : 'New']])" />
    @if ($bank && $banks === [])
        <x-alert tone="warning">Add the bank first: <a href="{{ route('workspace.banks.create') }}">add a bank</a>, then come back to add the account.</x-alert>
    @endif

    <form method="POST" action="{{ $editing ? route('workspace.accounts.update', $account->reference) : route('workspace.accounts.store') }}" novalidate data-warn-unsaved>
        @csrf
        @if ($editing) @method('PUT') @else <input type="hidden" name="account_type" value="{{ $type }}"> @endif
        <x-section title="Account details" class="mb-3">
            <div class="row g-3">
                <x-form.input name="name" label="Name" :value="$account?->name" :required="true" maxlength="150" col="col-md-6" :placeholder="$bank ? 'For example: Salary account' : 'For example: Wallet'" />
                @if ($bank)
                    <x-form.select name="bank_institution_id" label="Bank" :options="$banks" :value="$account?->bank_institution_id" :required="true" col="col-md-6" />
                    <x-form.select name="bank_account_subtype" label="Account type" :options="\App\Services\Finance\AccountManager::SUBTYPES" :value="$account?->bank_account_subtype ?? 'savings'" :placeholder="null" :required="true" col="col-md-6" />
                    <x-form.input name="account_number_last4" label="Last 4 digits of the account number" :value="$account?->account_number_last4" inputmode="numeric" maxlength="4" autocomplete="off" col="col-md-6" help="Optional, to recognise the account. Never enter the full number." />
                @endif
            </div>
        </x-section>
        <x-section title="Opening balance" subtitle="The balance on the start date. Transactions before this date cannot be recorded for this account." class="mb-3">
            <div class="row g-3">
                <x-form.currency name="opening_balance" label="Opening balance" :value="$account ? (string) $account->opening_balance : '0.00'" :required="true" col="col-md-6" help="Use a minus sign for an overdrawn account." />
                <x-form.input type="date" name="opening_balance_date" label="On date" :value="$account?->opening_balance_date?->format('Y-m-d') ?? \App\View\Display::today()" :required="true" col="col-md-6" />
            </div>
        </x-section>
        <x-section title="Options" class="mb-3">
            @if ($editing)
                <x-form.select name="status" label="Status" :options="\App\Services\Finance\AccountManager::STATUSES" :value="$account->status" :placeholder="null" col="col-md-6"
                    help="A closed account keeps its history and balance but cannot be used for new entries." />
            @endif
            <input type="hidden" name="include_in_net_worth" value="0">
            <x-form.check type="switch" name="include_in_net_worth" label="Include in net worth" :checked="$account ? $account->include_in_net_worth : true" />
            <x-form.textarea name="notes" label="Notes" :value="$account?->notes" rows="2" />
        </x-section>
        <x-form.actions>
            @if ($editing && auth()->user()->can('accounts.delete'))
                <x-button variant="outline-danger" icon="icon-trash-2" class="me-auto" data-bs-toggle="modal" data-bs-target="#delete-account">Delete</x-button>
            @endif
            <x-button :href="$editing ? route('workspace.accounts.show', $account->reference) : route('workspace.accounts.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add account' }}</x-button>
        </x-form.actions>
    </form>

    @if ($editing && auth()->user()->can('accounts.delete'))
        <x-slot:drawers>
            <x-confirm-modal id="delete-account" :title="'Delete '.$account->name.'?'" :action="route('workspace.accounts.destroy', $account->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">
                Only an account that no transaction or card uses can be deleted. To keep its history, close it instead.
            </x-confirm-modal>
        </x-slot:drawers>
    @endif
</x-layouts.app>
