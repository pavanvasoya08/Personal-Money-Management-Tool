{{-- Add or edit a subscription. A new price, cycle or category applies to charges opened from now on. --}}
@php
    $editing = $subscription !== null;
    $title = $editing ? 'Edit '.$subscription->name : 'Add subscription';
    $cancel = $editing ? route('workspace.subscriptions.show', $subscription->reference) : route('workspace.subscriptions.index');
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Subscriptions', 'href' => route('workspace.subscriptions.index')], $editing ? ['label' => $subscription->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])" />

    <form method="POST" action="{{ $editing ? route('workspace.subscriptions.update', $subscription->reference) : route('workspace.subscriptions.store') }}" novalidate data-warn-unsaved data-obligation-form>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Subscription">
                    <x-form.input name="name" label="Name" :value="$subscription?->name" :required="true" maxlength="150" placeholder="For example: Streaming service" />
                    <x-form.select name="contact_id" label="Provider" :options="$contacts" :value="$subscription?->contact_id" placeholder="None" data-searchable help="Optional, from your payees." />
                    <div class="row g-3">
                        <x-form.currency name="amount" label="Price per cycle" :value="$subscription ? (string) $subscription->amount : null" :required="true" col="col-md-6"
                            :help="$editing ? 'A new price applies to the next charge; open and past charges keep theirs.' : null" />
                        <x-form.select name="billing_cycle" label="Renews" :options="\App\Support\Recurrence::BILLING_CYCLES" :value="$subscription?->billing_cycle ?? 'monthly'" :placeholder="null" :required="true" col="col-md-6" data-toggle-source />
                    </div>
                    <div class="row g-3" data-show-for="billing_cycle=custom_days">
                        <x-form.input type="number" name="cycle_days" label="Days in a cycle" :value="$subscription?->cycle_days" min="1" max="3660" col="col-md-6" />
                    </div>
                    <x-form.input type="date" name="next_renewal_date" label="Next renewal (payment due)" :value="$subscription?->next_renewal_date?->format('Y-m-d')" :required="true"
                        help="A month-end date keeps its day: 31 Jan, 28 Feb, 31 Mar…" />
                </x-section>
                <x-section title="When it is paid" class="mt-3">
                    <x-form.select name="category_id" label="Expense category" :options="$categories" :value="$subscription?->category_id" :required="true" placeholder="Choose…" />
                    <x-form.select name="holding" label="Usually paid from" :options="$holdings" :value="$holding" placeholder="Choose when paying" help="Suggested when you record a payment; you can change it each time." />
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="How subscriptions count">
                    <ul class="fs-sm ps-3 mb-0">
                        <li class="mb-1">A renewal reminds you; it never records or pays anything by itself.</li>
                        <li class="mb-1">Each payment you record is an ordinary expense in this category, from the account or card you choose.</li>
                        <li>A card payment adds to the card's outstanding; paying the card bill later is not another expense.</li>
                    </ul>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Add subscription' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
