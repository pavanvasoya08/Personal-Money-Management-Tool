{{--
    Add or edit a card. The card type cannot change after creation. Never asks for the full card number,
    expiry date, CVV or PIN.
--}}
@php
    $editing = $card !== null;
    $types = \App\Services\Finance\CardManager::TYPES;
    $title = $editing ? 'Edit '.$card->name : 'Add '.strtolower($types[$type]);
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Cards', 'href' => route('workspace.cards.index')], $editing ? ['label' => $card->name, 'href' => route('workspace.cards.show', $card->reference)] : null, ['label' => $editing ? 'Edit' : 'New']])" />
    @if (! $editing)
        <ul class="nav nav-pills pmm-bin-switch mb-3" aria-label="Card type">
            @foreach ($types as $value => $label)
                <li class="nav-item"><a @class(['nav-link', 'active' => $type === $value]) @if ($type === $value) aria-current="page" @endif href="{{ route('workspace.cards.create', ['type' => $value]) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    @endif
    @if ($type === 'debit' && $bankAccounts === [])
        <x-alert tone="warning">A debit card spends from a bank account. <a href="{{ route('workspace.accounts.create') }}">Add the bank account</a> first.</x-alert>
    @endif

    <form method="POST" action="{{ $editing ? route('workspace.cards.update', $card->reference) : route('workspace.cards.store') }}" novalidate data-warn-unsaved>
        @csrf
        @if ($editing) @method('PUT') @else <input type="hidden" name="card_type" value="{{ $type }}"> @endif
        <x-section title="Card details" subtitle="Only the last 4 digits are kept, to help you recognise the card." class="mb-3">
            <div class="row g-3">
                <x-form.input name="name" label="Name" :value="$card?->name" :required="true" maxlength="150" col="col-md-6" placeholder="For example: Travel card" />
                <x-form.select name="issuer_bank_institution_id" label="Issuing bank" :options="$banks" :value="$card?->issuer_bank_institution_id" placeholder="Not set" col="col-md-6" />
                <x-form.select name="network" label="Network" :options="\App\Services\Finance\CardManager::NETWORKS" :value="$card?->network" placeholder="Not set" col="col-md-6" />
                <x-form.input name="card_last4" label="Last 4 digits" :value="$card?->card_last4" inputmode="numeric" maxlength="4" autocomplete="off" col="col-md-6" />
                @if ($type === 'debit')
                    <x-form.select name="linked_account_id" label="Spends from bank account" :options="$bankAccounts" :value="$card?->linked_account_id" :required="true" col="col-md-6"
                        help="Spends with this card reduce this account's balance." />
                @endif
            </div>
        </x-section>

        @if ($type === 'credit')
            <x-section title="Limit and opening outstanding" subtitle="What you owed on the opening date. Transactions before that date cannot be recorded for this card." class="mb-3">
                <div class="row g-3">
                    <x-form.currency name="credit_limit" label="Credit limit" :value="$card?->credit_limit !== null ? (string) $card->credit_limit : null" col="col-md-4" />
                    <x-form.currency name="opening_outstanding" label="Opening outstanding" :value="$card ? (string) $card->opening_outstanding : '0.00'" :required="true" col="col-md-4" />
                    <x-form.input type="date" name="opening_outstanding_date" label="On date" :value="$card?->opening_outstanding_date?->format('Y-m-d') ?? \App\View\Display::today()" :required="true" col="col-md-4" />
                    <x-form.input type="number" name="statement_day" label="Statement day" :value="$card?->statement_day" min="1" max="31" col="col-md-4" help="Day of the month (1–31). Optional." />
                    <x-form.input type="number" name="payment_due_day" label="Payment due day" :value="$card?->payment_due_day" min="1" max="31" col="col-md-4" help="Day of the month (1–31). Used for the bill reminder and the next due date." />
                </div>
            </x-section>
        @elseif ($type === 'prepaid')
            <x-section title="Opening balance" subtitle="The balance available on the card on the opening date." class="mb-3">
                <div class="row g-3">
                    <x-form.currency name="opening_available" label="Available balance" :value="$card ? \App\Support\Money::negate((string) $card->opening_outstanding) : '0.00'" :required="true" col="col-md-6" />
                    <x-form.input type="date" name="opening_outstanding_date" label="On date" :value="$card?->opening_outstanding_date?->format('Y-m-d') ?? \App\View\Display::today()" :required="true" col="col-md-6" />
                </div>
            </x-section>
        @endif

        @if ($editing)
            <x-section title="Status" class="mb-3">
                <x-form.select name="status" label="Status" :options="\App\Services\Finance\CardManager::STATUSES" :value="$card->status" :placeholder="null" col="col-md-6"
                    help="A blocked or closed card keeps its history but cannot be used for new entries." />
            </x-section>
        @endif

        <x-form.actions>
            @if ($editing && auth()->user()->can('cards.delete'))
                <x-button variant="outline-danger" icon="icon-trash-2" class="me-auto" data-bs-toggle="modal" data-bs-target="#delete-card">Delete</x-button>
            @endif
            <x-button :href="$editing ? route('workspace.cards.show', $card->reference) : route('workspace.cards.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add card' }}</x-button>
        </x-form.actions>
    </form>

    @if ($editing && auth()->user()->can('cards.delete'))
        <x-slot:drawers>
            <x-confirm-modal id="delete-card" :title="'Delete '.$card->name.'?'" :action="route('workspace.cards.destroy', $card->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">
                Only a card that no transaction uses can be deleted. To keep its history, mark it closed instead.
            </x-confirm-modal>
        </x-slot:drawers>
    @endif
</x-layouts.app>
