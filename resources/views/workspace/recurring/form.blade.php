{{-- Add or edit a recurring transaction. Editing changes only what is not confirmed yet. --}}
@php
    $editing = $rule !== null;
    $kind = old('txn_type', $type);
    $title = $editing ? 'Edit '.$rule->name : 'New recurring '.strtolower(\App\Services\Obligations\RecurringManager::TYPES[$kind] ?? 'transaction');
    $cancel = $editing ? route('workspace.recurring.show', $rule->reference) : route('workspace.recurring.index');
    $holding = $rule?->source_card_id ? 'card:'.$rule->source_card_id : ($rule?->source_account_id ? 'account:'.$rule->source_account_id : null);
    $to = $rule?->destination_card_id ? 'card:'.$rule->destination_card_id : ($rule?->destination_account_id ? 'account:'.$rule->destination_account_id : null);
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Recurring transactions', 'href' => route('workspace.recurring.index')], $editing ? ['label' => $rule->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])"
        subtitle="On each due date it waits for you to confirm the actual amount and date. Nothing is recorded automatically." />

    <form method="POST" action="{{ $editing ? route('workspace.recurring.update', $rule->reference) : route('workspace.recurring.store') }}" novalidate data-warn-unsaved data-obligation-form>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="What">
                    @if ($editing)
                        <input type="hidden" name="txn_type_display" value="{{ $kind }}" data-toggle-value="txn_type">
                        <p class="mb-3"><x-txn-type-badge :type="$kind" /></p>
                    @else
                        <x-form.select name="txn_type" label="Type" :options="\App\Services\Obligations\RecurringManager::TYPES" :value="$kind" :placeholder="null" :required="true" data-toggle-source />
                    @endif
                    <x-form.input name="name" label="Name" :value="$rule?->name" :required="true" maxlength="150" placeholder="For example: Salary, Rent, Electricity" />
                    <x-form.currency name="amount" label="Usual amount" :value="$rule ? (string) $rule->amount : null" :required="true" help="You can change it each time you confirm." />
                    <div data-show-for="txn_type=income,expense">
                        <x-form.select name="holding" label="Account or card" :options="$holdings" :value="$holding" placeholder="Choose…" help="Income is received into an account; an expense can also be paid by card." />
                    </div>
                    <div class="row g-3" data-show-for="txn_type=transfer">
                        <x-form.select name="from" label="From account" :options="['Accounts' => $holdings['Accounts']]" :value="$rule?->source_account_id ? 'account:'.$rule->source_account_id : null" placeholder="Choose…" col="col-md-6" />
                        <x-form.select name="to" label="To" :options="$destinations" :value="$to" placeholder="Choose…" col="col-md-6" help="Another account, or a credit or prepaid card (bill payment, top-up)." />
                    </div>
                    <div data-show-for="txn_type=income">
                        <x-form.select name="category_id" label="Income category" :options="$incomeCategories" :value="$rule?->category_id" placeholder="Choose…" id="category-income" data-category-for="income" />
                    </div>
                    <div data-show-for="txn_type=expense">
                        <x-form.select name="category_id" label="Expense category" :options="$expenseCategories" :value="$rule?->category_id" placeholder="Choose…" id="category-expense" data-category-for="expense" />
                    </div>
                    <div class="row g-3">
                        <x-form.select name="contact_id" label="Payee or payer" :options="$contacts" :value="$rule?->contact_id" placeholder="None" col="col-md-6" data-searchable />
                        <x-form.select name="payment_method_id" label="Payment method" :options="$methods" :value="$rule?->payment_method_id" placeholder="None" col="col-md-6" />
                    </div>
                    <x-form.input name="description" label="Description" :value="$rule?->description" maxlength="255" />
                </x-section>
                <x-section title="When" class="mt-3">
                    <div class="row g-3">
                        <x-form.select name="frequency" label="Repeats" :options="\App\Support\Recurrence::RULE_FREQUENCIES" :value="$rule?->frequency ?? 'monthly'" :placeholder="null" :required="true" col="col-md-6" />
                        <x-form.input type="number" name="interval" label="Every" :value="$rule?->interval ?? 1" min="1" max="366" :required="true" col="col-md-6" help="1 = every period, 2 = every other period…" />
                    </div>
                    <div class="row g-3">
                        <x-form.input type="date" name="start_date" label="First date" :value="$rule?->start_date?->format('Y-m-d') ?? $today" :required="true" col="col-md-6" help="Later dates keep its day; the 31st becomes the last day of shorter months." />
                        <x-form.input type="date" name="end_date" label="Last date" :value="$rule?->end_date?->format('Y-m-d')" col="col-md-6" help="Optional." />
                    </div>
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="How it works">
                    <ul class="fs-sm ps-3 mb-0">
                        <li class="mb-1">On each due date the entry waits for you, with a reminder.</li>
                        <li class="mb-1">Confirm it with the actual amount, date and account: only then is a transaction recorded and your balance changed.</li>
                        <li>Skip it if it did not happen. Expected amounts never count in your totals.</li>
                    </ul>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Save' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
