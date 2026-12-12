{{-- Add or edit a bank. No internet-banking credentials are ever asked for or stored. --}}
@php $editing = $bank !== null; $title = $editing ? 'Edit '.$bank->name : 'Add bank'; @endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Accounts', 'href' => route('workspace.accounts.index')], ['label' => 'Banks', 'href' => route('workspace.banks.index')], ['label' => $editing ? $bank->reference : 'New']]" />
    <form method="POST" action="{{ $editing ? route('workspace.banks.update', $bank->reference) : route('workspace.banks.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-section title="Bank details" subtitle="Never enter internet-banking user names or passwords anywhere in this application." class="mb-3">
            <div class="row g-3">
                <x-form.input name="name" label="Bank name" :value="$bank?->name" :required="true" maxlength="150" col="col-md-6" />
                <x-form.input name="branch" label="Branch" :value="$bank?->branch" maxlength="150" col="col-md-6" />
                <x-form.input name="ifsc_code" label="IFSC" :value="$bank?->ifsc_code" maxlength="11" autocomplete="off" class="text-uppercase" col="col-md-6" help="Optional. 11 characters, for example ABCD0123456." />
            </div>
            <x-form.textarea name="notes" label="Notes" :value="$bank?->notes" rows="2" />
        </x-section>
        <x-form.actions>
            <x-button :href="route('workspace.banks.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add bank' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
