{{-- Add or edit a payee or payer. --}}
@php $editing = $contact !== null; $title = $editing ? 'Edit '.$contact->name : 'Add payee or payer'; @endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Payees and payers', 'href' => route('workspace.contacts.index')], ['label' => $editing ? $contact->reference : 'New']]" />
    <form method="POST" action="{{ $editing ? route('workspace.contacts.update', $contact->reference) : route('workspace.contacts.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <x-section title="Details" class="mb-3">
            <div class="row g-3">
                <x-form.input name="name" label="Name" :value="$contact?->name" :required="true" maxlength="150" col="col-md-6" />
                <x-form.select name="contact_type" label="Type" :options="\App\Services\Finance\ContactManager::TYPES" :value="$contact?->contact_type ?? 'person'" :placeholder="null" :required="true" col="col-md-6" />
                <x-form.input type="tel" name="phone" label="Phone" :value="$contact?->phone" maxlength="20" autocomplete="off" col="col-md-6" />
                <x-form.input type="email" name="email" label="Email" :value="$contact?->email" maxlength="191" autocomplete="off" col="col-md-6" />
            </div>
            <x-form.textarea name="notes" label="Notes" :value="$contact?->notes" rows="2" />
        </x-section>
        <x-form.actions>
            <x-button :href="route('workspace.contacts.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Add' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
