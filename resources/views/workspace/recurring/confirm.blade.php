{{--
    Confirm one occurrence (the mandatory manual step): the expected transaction is filled in from the rule and
    the user records what actually happened. Only this creates a transaction.
--}}
@php
    $r = $rule;
    $d = $defaults;
    $cancel = route('workspace.recurring.show', $r->reference);
    $title = 'Confirm '.$r->name;
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Recurring transactions', 'href' => route('workspace.recurring.index')], ['label' => $r->reference, 'href' => $cancel], ['label' => 'Confirm']]"
        :subtitle="'Due '.\App\View\Display::calendarDate($occurrence->due_date->format('Y-m-d')).' · expected '.\App\Support\Money::format((string) $r->amount)" />

    @if ($occurrence->status !== 'pending_confirmation')
        <x-alert tone="info">This occurrence is already {{ strtolower(\App\Services\Obligations\RecurringManager::OCCURRENCE_STATUSES[$occurrence->status]) }}.</x-alert>
    @else
        <form method="POST" action="{{ route('workspace.recurring.confirm', [$r->reference, $occurrence->id]) }}" novalidate data-obligation-form>
            @csrf
            @include('workspace._duplicate-warning', ['cancel' => $cancel])
            <div class="row g-3">
                <div class="col-lg-8">
                    <x-section title="What actually happened">
                        <p class="mb-3"><x-txn-type-badge :type="$r->txn_type" /></p>
                        <div class="row g-3">
                            <x-form.currency name="amount" label="Amount" :value="$d['amount']" :required="true" col="col-md-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$d['occurred_at']" :required="true" col="col-md-6" help="The date it actually happened; it decides the month it counts in." />
                        </div>
                        @if ($r->txn_type === 'transfer')
                            <div class="row g-3">
                                <x-form.select name="from" label="From account" :options="['Accounts' => $holdings['Accounts']]" :value="$d['from']" :required="true" placeholder="Choose…" col="col-md-6" />
                                <x-form.select name="to" label="To" :options="$destinations" :value="$d['to']" :required="true" placeholder="Choose…" col="col-md-6" />
                            </div>
                        @else
                            <x-form.select name="holding" :label="$r->txn_type === 'income' ? 'Received into' : 'Paid from'" :options="$holdings" :value="$d['holding']" :required="true" placeholder="Choose…" />
                            <x-form.select name="category_id" label="Category" :options="$categories" :value="$d['category_id']" :required="true" placeholder="Choose…" />
                        @endif
                        <div class="row g-3">
                            <x-form.select name="contact_id" label="Payee or payer" :options="$contacts" :value="$d['contact_id']" placeholder="None" col="col-md-6" data-searchable />
                            <x-form.select name="payment_method_id" label="Payment method" :options="$methods" :value="$d['payment_method_id']" placeholder="None" col="col-md-6" />
                        </div>
                        <x-form.input name="description" label="Description" :value="$d['description']" maxlength="255" />
                        <x-form.textarea name="notes" label="Notes" rows="2" />
                    </x-section>
                </div>
                <div class="col-lg-4">
                    <x-section title="When you confirm">
                        <ul class="fs-sm ps-3 mb-0">
                            <li class="mb-1">One transaction is recorded in Transactions with these details.</li>
                            <li class="mb-1">Balances and {{ $r->txn_type === 'transfer' ? 'both accounts' : ($r->txn_type === 'income' ? 'income' : 'expenses') }} change only now.</li>
                            <li>This occurrence can be confirmed only once.</li>
                        </ul>
                    </x-section>
                </div>
            </div>
            <x-form.actions class="mt-3">
                <x-button :href="$cancel" variant="default">Cancel</x-button>
                <x-button type="submit" icon="icon-check" data-loading-text="Saving…">Confirm and record</x-button>
            </x-form.actions>
        </form>
    @endif
</x-layouts.app>
