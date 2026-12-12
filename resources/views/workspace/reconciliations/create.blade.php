{{-- Start a reconciliation: which account or card, and the statement's date and closing balance. --}}
<x-layouts.app title="Reconcile a statement">
    <x-page-header title="Reconcile a statement" :breadcrumbs="[['label' => 'Reconciliation', 'href' => route('workspace.reconciliations.index')], ['label' => 'New']]"
        subtitle="Enter what the statement shows. Next you tick each entry that appears on it." />

    <form method="POST" action="{{ route('workspace.reconciliations.store') }}" novalidate>
        @csrf
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Statement">
                    <x-form.select name="holding" label="Account or card" :required="true" placeholder="Choose an account or card" :value="old('holding', $holding)"
                        help="A debit card spends from its bank account, so reconcile that account.">
                        @foreach ($holdingOptions as $group => $options)
                            @if ($options)
                                <optgroup label="{{ $group }}">
                                    @foreach ($options as $option)
                                        <option value="{{ $option['value'] }}" @selected(old('holding', $holding) === $option['value'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        @endforeach
                    </x-form.select>
                    <div class="row g-3">
                        <x-form.input type="date" name="statement_date" label="Statement date" :required="true" col="col-md-6" help="The last day the statement covers." />
                        <x-form.currency name="statement_closing_balance" label="Closing balance on the statement" :required="true" col="col-md-6"
                            help="For a credit card, the amount owed. Use a minus sign for a negative balance." />
                    </div>
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="How it works">
                    <ol class="fs-sm ps-3 mb-0">
                        <li class="mb-1">The starting balance is the last completed reconciliation's statement balance, or the opening balance.</li>
                        <li class="mb-1">Tick each entry that appears on the statement.</li>
                        <li>When the difference is ₹0.00 you can complete it. Entries you did not tick stay open for the next statement.</li>
                    </ol>
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="route('workspace.reconciliations.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-arrow-right" data-loading-text="Starting…">Start</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
