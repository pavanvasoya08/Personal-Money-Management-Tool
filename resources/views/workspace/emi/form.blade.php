{{--
    New EMI plan, or edit its name, lender and default paying account. How the loan was paid out decides what is
    recorded: into an account (the credit is recorded), to a seller (the purchases are recorded as expenses funded
    by the plan, D-07) or a credit card EMI (nothing new: the purchase is already on the card).
--}}
@php
    $editing = $emi !== null;
    $title = $editing ? 'Edit '.$emi->name : 'New EMI plan';
    $cancel = $editing ? route('workspace.emi.show', $emi->reference) : route('workspace.emi.index');
    $purchases = array_values((array) old('purchases', [['category_id' => null, 'amount' => null, 'description' => null]]));
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'EMI', 'href' => route('workspace.emi.index')], $editing ? ['label' => $emi->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])"
        :subtitle="$editing ? 'The loan terms and schedule stay as set. Use prepayment or foreclosure on the plan page to change them.' : 'The installments are worked out with the reducing-balance method Indian lenders use.'" />

    <form method="POST" action="{{ $editing ? route('workspace.emi.update', $emi->reference) : route('workspace.emi.store') }}" novalidate data-warn-unsaved data-obligation-form data-emi-form data-calculate-url="{{ $editing ? '' : route('workspace.emi.calculate') }}">
        @csrf
        @if ($editing) @method('PUT') @endif
        @include('workspace._duplicate-warning', ['cancel' => $cancel])
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Plan">
                    <x-form.input name="name" label="Name" :value="$emi?->name" :required="true" maxlength="150" placeholder="For example: Home loan — SBI" />
                    <div class="row g-3">
                        <x-form.select name="lender_contact_id" label="Lender" :options="$contacts" :value="$emi?->lender_contact_id" placeholder="None" col="col-md-6" data-searchable />
                        <x-form.select name="payment_account_id" label="Usually paid from" :options="collect($accounts)->mapWithKeys(fn ($l, $k) => [substr($k, 8) => $l])->all()" :value="$emi?->payment_account_id" placeholder="Choose when paying" col="col-md-6" />
                    </div>
                </x-section>

                @unless ($editing)
                    <x-section title="Loan" class="mt-3">
                        <x-form.select name="source" label="Type" :options="\App\Services\Obligations\EmiManager::SOURCES" :value="old('source', 'bank_loan')" :placeholder="null" :required="true" data-toggle-source />
                        <div data-show-for="source=card_emi">
                            <x-form.select name="card_id" label="Credit card" :options="$cards" placeholder="Choose the card" help="The purchase is already on this card; each installment adds only its interest and fees to the card." />
                        </div>
                        <div data-show-for="source=bank_loan,other">
                            <x-form.select name="disbursement_mode" label="How the loan was paid out" :options="['to_account' => 'Into my account', 'to_seller' => 'Straight to the seller (car, phone…)']" :value="old('disbursement_mode', 'to_account')" :placeholder="null" data-toggle-source />
                        </div>
                        <div class="row g-3">
                            <x-form.currency name="principal" label="Loan amount" :required="true" col="col-md-4" data-emi-input />
                            <x-form.input name="interest_rate_annual" label="Rate (% a year)" :required="true" inputmode="decimal" col="col-md-4" help="0 for a no-cost EMI." data-emi-input />
                            <x-form.input type="number" name="tenure_months" label="Months" :required="true" min="1" max="600" col="col-md-4" data-emi-input />
                        </div>
                        <div class="row g-3">
                            <x-form.currency name="emi_amount" label="EMI" col="col-md-6" help="Leave empty to use the calculated EMI, or enter the lender's figure." />
                            <x-form.input type="date" name="first_due_date" label="First installment due" :required="true" col="col-md-6" />
                        </div>
                        <p class="fs-sm text-muted mb-0" data-emi-preview aria-live="polite"></p>
                    </x-section>

                    <x-section title="Loan amount paid out" class="mt-3" data-show-for="source=bank_loan,other">
                        <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" />
                        <div data-show-for="disbursement_mode=to_account">
                            <x-form.select name="account" label="Paid into" :options="$accounts" placeholder="Choose an account" help="Recorded as money borrowed: your balance rises, and so does what you owe. It is not income." />
                        </div>
                        <div data-show-for="disbursement_mode=to_seller">
                            <p class="fs-sm text-muted">What the lender paid for. These are your expenses (once, on this date); no account balance changes. Together they must equal the loan amount.</p>
                            <div class="pmm-split mb-1" data-repeater data-repeater-min="1">
                                <div class="pmm-split-head"><span class="form-label mb-0">Purchases</span><span class="fs-sm text-muted" data-purchase-sum aria-live="polite"></span></div>
                                <div class="pmm-split-rows" data-repeater-rows>
                                    @foreach ($purchases as $i => $row)
                                        @include('workspace.emi._purchase', ['i' => $i, 'row' => (array) $row])
                                    @endforeach
                                </div>
                                <template data-repeater-template>@include('workspace.emi._purchase', ['i' => '__INDEX__', 'row' => []])</template>
                                <button type="button" class="btn btn-plain btn-sm mt-1" data-repeater-add><i class="icon-plus" aria-hidden="true"></i> Add a purchase</button>
                                <x-form.error name="purchases" />
                            </div>
                        </div>
                    </x-section>
                @endunless
            </div>
            <div class="col-lg-4">
                <x-section title="How EMI counts">
                    <ul class="fs-sm ps-3 mb-0">
                        <li class="mb-1">Only the interest part of an installment is an expense (Interest Paid); late fees and charges go to Loan Fees.</li>
                        <li class="mb-1">The principal part lowers what you owe; it is never another expense.</li>
                        <li class="mb-1">A loan paid to a seller counts the purchase as your expense once, when it is made.</li>
                        <li>A card EMI's purchase is already in the card outstanding; installments add only interest and fees to the card.</li>
                    </ul>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Create plan' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
