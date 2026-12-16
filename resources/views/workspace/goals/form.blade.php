{{-- Add or edit a financial goal. The linked account is optional: it is where money for the goal is kept. --}}
@php
    $editing = $goal !== null;
    $title = $editing ? 'Edit '.$goal->name : 'New goal';
    $cancel = $editing ? route('workspace.goals.show', $goal->reference) : route('workspace.goals.index');
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Financial goals', 'href' => route('workspace.goals.index')], $editing ? ['label' => $goal->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])" />

    <form method="POST" action="{{ $editing ? route('workspace.goals.update', $goal->reference) : route('workspace.goals.store') }}" novalidate data-warn-unsaved>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Goal">
                    <x-form.input name="name" label="Name" :value="$goal?->name" :required="true" maxlength="150" placeholder="For example: Emergency fund" />
                    <div class="row g-3">
                        <x-form.currency name="target_amount" label="Target amount" :value="$goal ? (string) $goal->target_amount : null" :required="true" col="col-md-6" />
                        <x-form.input type="date" name="target_date" label="Target date" :value="$goal?->target_date?->format('Y-m-d')" col="col-md-6" help="Optional. With a date, the goal shows what is needed each month." />
                    </div>
                    <x-form.select name="linked_account_id" label="Account where the money is kept" :options="$accounts" :value="$goal?->linked_account_id" placeholder="None"
                        help="Optional. When you add money you can also record the transfer into this account." />
                    <x-form.textarea name="notes" label="Notes" :value="$goal?->notes" rows="3" />
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="How goals count">
                    <ul class="fs-sm ps-3 mb-0">
                        <li class="mb-1">Adding money to a goal only sets it aside: it is never an expense and never changes your net worth.</li>
                        <li class="mb-1">If the money also moves to another account, that is recorded as a transfer.</li>
                        <li>When the target is reached you get a notification (and an email, unless turned off in Preferences).</li>
                    </ul>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Create goal' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
