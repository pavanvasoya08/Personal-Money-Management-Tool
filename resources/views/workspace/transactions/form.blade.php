{{--
    Add or edit a transaction (prototype: transaction form). The type switch shows the fields that fit;
    without JavaScript every field shows and the server still applies the rules for the chosen type. The date
    and time are entered in the user's own timezone and stored in UTC.
--}}
@php
    $editing = $transaction !== null;
    $type = old('type', $values['type']);
    $selectedHolding = old('holding', $values['holding'] ?? null);
    $selectedFrom = old('from', $values['from'] ?? null);
    $selectedTo = old('to', $values['to'] ?? null);
    $selectedCategory = old('category_id', $transaction?->category_id);
    $title = $editing ? 'Edit '.$transaction->reference : 'Add transaction';
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Transactions', 'href' => route('workspace.transactions.index')], $editing ? ['label' => $transaction->reference, 'href' => route('workspace.transactions.show', $transaction->reference)] : null, ['label' => $editing ? 'Edit' : 'New']])"
        subtitle="Amounts are in Indian Rupees. Only completed entries change balances." />

    @if (! $hasHoldings && ! $editing)
        <x-alert tone="warning">You have no active account yet. <a href="{{ route('workspace.accounts.create') }}">Add an account</a> first: every transaction is paid from or received into one.</x-alert>
    @endif

    <form method="POST" action="{{ $editing ? route('workspace.transactions.update', $transaction->reference) : route('workspace.transactions.store') }}" novalidate data-txn-form>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Details">
                    <div class="mb-3">
                        <x-form.label :required="true">Type</x-form.label>
                        <div><x-segmented name="type" label="Transaction type" :value="$type" :options="['expense' => 'Expense', 'income' => 'Income', 'transfer' => 'Transfer']" /></div>
                        <x-form.error name="type" />
                    </div>
                    <div class="row g-3">
                        <x-form.currency name="amount" label="Amount" :value="$editing ? (string) $transaction->amount : null" :required="true" col="col-md-6" />
                        <x-form.input type="datetime-local" name="occurred_at" label="Happened on" :value="$values['occurred_at']" :required="true" col="col-md-6" help="Your local date and time." />
                    </div>

                    <div data-show-for="expense income">
                        <x-form.select name="holding" label="Paid from / received in" :required="true" placeholder="Choose an account or card" :value="$selectedHolding"
                            help="Income goes into an account. A debit-card spend is taken from the card's linked bank account.">
                            @foreach ($holdingGroups as $group => $options)
                                @if ($options)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $option)
                                            <option value="{{ $option['value'] }}" data-kind="{{ $option['kind'] }}" @selected($selectedHolding === $option['value'])>{{ $option['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </x-form.select>
                        <x-form.select name="category_id" label="Category" :required="true" placeholder="Choose a category" :value="$selectedCategory">
                            @foreach ($categoryOptions as $option)
                                <option value="{{ $option['value'] }}" data-kind="{{ $option['kind'] }}" @selected($selectedCategory === $option['value'])>{{ $option['label'] }}</option>
                            @endforeach
                        </x-form.select>
                        @can('categories.create')
                            <p class="fs-sm mt-n2"><a href="{{ route('workspace.categories.create', ['kind' => $type === 'income' ? 'income' : 'expense']) }}" target="_blank" rel="noopener">Add a category</a> (opens in a new tab)</p>
                        @endcan
                    </div>

                    <div class="row g-3" data-show-for="transfer">
                        <x-form.select name="from" label="From account" :required="true" placeholder="Choose an account" :value="$selectedFrom" col="col-md-6">
                            @foreach ($holdingGroups['Accounts'] as $option)
                                <option value="{{ $option['value'] }}" @selected($selectedFrom === $option['value'])>{{ $option['label'] }}</option>
                            @endforeach
                        </x-form.select>
                        <x-form.select name="to" label="To" :required="true" placeholder="Choose an account or card" :value="$selectedTo" col="col-md-6"
                            help="Paying a credit card bill or loading a prepaid card is a transfer.">
                            <optgroup label="Accounts">
                                @foreach ($holdingGroups['Accounts'] as $option)
                                    <option value="{{ $option['value'] }}" @selected($selectedTo === $option['value'])>{{ $option['label'] }}</option>
                                @endforeach
                            </optgroup>
                            @php $payable = array_filter($holdingGroups['Cards'], fn ($o) => $o['kind'] !== 'debit'); @endphp
                            @if ($payable)
                                <optgroup label="Credit and prepaid cards">
                                    @foreach ($payable as $option)
                                        <option value="{{ $option['value'] }}" @selected($selectedTo === $option['value'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </x-form.select>
                    </div>

                    <x-form.input name="description" label="Description" :value="$transaction?->description" maxlength="255" placeholder="For example: Weekly groceries" />
                    <x-form.textarea name="notes" label="Notes" :value="$transaction?->notes" rows="3" />
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="More">
                    <x-form.select name="status" label="Status" :options="\App\Services\Finance\TransactionTypeRules::STATUSES" :value="old('status', $values['status'])" :placeholder="null" :required="true" />
                    <x-form.select name="contact_id" label="Payee or payer" :options="$contactOptions" :value="$transaction?->contact_id" placeholder="None" />
                    <div data-show-for="expense income">
                        <x-form.select name="payment_method_id" label="Payment method" :options="$methodOptions" :value="$transaction?->payment_method_id" placeholder="Not recorded" />
                    </div>
                    @if ($editing)
                        <dl class="pmm-meta fs-sm mb-0">
                            <dt>Reference</dt><dd><span class="ref">{{ $transaction->reference }}</span></dd>
                            <dt>Recorded on</dt><dd>{{ \App\View\Display::dateTime($transaction->created_at) }}</dd>
                        </dl>
                    @endif
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$editing ? route('workspace.transactions.show', $transaction->reference) : route('workspace.transactions.index')" variant="default">Cancel</x-button>
            @unless ($editing)
                <x-button type="submit" variant="default" name="after" value="another" icon="bi-plus-lg">Save and add another</x-button>
            @endunless
            <x-button type="submit" icon="bi-check2" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Save' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
