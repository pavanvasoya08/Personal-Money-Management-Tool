{{--
    Record money lent or borrowed, or edit a loan's person, interest terms, due date and notes. The amount, the
    account and the date stay as recorded (delete the loan and record it again to change them).
--}}
@php
    $editing = $loan !== null;
    $lent = ($editing ? $loan->direction : old('direction', $direction)) === 'lent';
    $title = $editing ? 'Edit '.$loan->reference : ($lent ? 'Money I lent' : 'Money I borrowed');
    $cancel = $editing ? route('workspace.loans.show', $loan->reference) : route('workspace.loans.index');
    $interest = old('interest_type', $loan?->interest_type ?? 'none');
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Lending and borrowing', 'href' => route('workspace.loans.index')], $editing ? ['label' => $loan->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])"
        subtitle="The money that changes hands is recorded as a transaction, but it is never income or expense." />

    <form method="POST" action="{{ $editing ? route('workspace.loans.update', $loan->reference) : route('workspace.loans.store') }}" novalidate data-warn-unsaved data-obligation-form>
        @csrf
        @if ($editing) @method('PUT') @endif
        @include('workspace._duplicate-warning', ['cancel' => $cancel])
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Loan">
                    @unless ($editing)
                        <div class="mb-3">
                            <x-segmented name="direction" label="What happened" :value="old('direction', $direction)" :options="['lent' => 'I lent money', 'borrowed' => 'I borrowed money']" />
                            <x-form.error name="direction" />
                        </div>
                    @endunless
                    <x-form.select name="contact_id" label="Person or organization" :options="$contacts" :value="$loan?->contact_id" :required="true" placeholder="Choose…" data-searchable
                        help="From your payees and payers. Add a new one in Contacts first." />
                    @unless ($editing)
                        <div class="row g-3">
                            <x-form.currency name="principal" label="Amount" :required="true" col="col-md-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-md-6" />
                        </div>
                        <x-form.select name="account" label="Account" :options="$accounts" :required="true" placeholder="Choose an account" help="Where the money went from (lent) or came into (borrowed)." />
                    @endunless
                    <x-form.input type="date" name="due_date" label="Due back by" :value="$loan?->due_date?->format('Y-m-d')" help="Optional. Used for reminders and simple interest." />
                </x-section>

                <x-section title="Interest" class="mt-3">
                    <x-form.select name="interest_type" label="Interest" :options="\App\Services\Obligations\LoanManager::INTEREST_TYPES" :value="$interest" :placeholder="null" data-toggle-source />
                    <div class="row g-3" data-show-for="interest_type=simple">
                        <x-form.input name="interest_rate_annual" label="Rate (% a year)" :value="$loan?->interest_rate_annual !== null ? rtrim(rtrim((string) $loan->interest_rate_annual, '0'), '.') : null" inputmode="decimal" col="col-md-6"
                            help="Interest = amount × rate × days to the due date ÷ 365. Without a due date, enter the interest part of each repayment." />
                    </div>
                    <div class="row g-3" data-show-for="interest_type=fixed_amount">
                        <x-form.currency name="interest_fixed_amount" label="Interest agreed" :value="$loan?->interest_fixed_amount !== null ? (string) $loan->interest_fixed_amount : null" col="col-md-6" />
                    </div>
                </x-section>

                <x-section title="Notes" class="mt-3">
                    <x-form.textarea name="notes" label="Notes" :value="$loan?->notes" rows="3" />
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="How it counts">
                    <ul class="fs-sm ps-3 mb-0">
                        <li class="mb-1">Lending moves money out of your account; it becomes money owed to you, not an expense.</li>
                        <li class="mb-1">Borrowing brings money in; it becomes money you owe, not income.</li>
                        <li class="mb-1">Each repayment is split into interest (income or expense) and principal.</li>
                        <li>A loan that will never be repaid can be written off from its page.</li>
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
