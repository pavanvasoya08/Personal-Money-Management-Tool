{{--
    Add or edit a transaction (prototype: transaction form). The type switch shows the fields that fit;
    without JavaScript every field shows and the server still applies the rules for the chosen type. The date
    and time are entered in the user's own timezone and stored in UTC.

    Phase 7: income and expenses can be split across categories (the parts must add up to the amount); a refund
    is recorded from the expense it refunds and takes its category; a possible duplicate is shown before saving,
    with "Save anyway".
--}}
@php
    $editing = $transaction !== null;
    $original ??= null;
    $refundState ??= null;
    $reconciled ??= [];
    $isRefund = $original !== null;
    $type = $isRefund ? 'refund' : old('type', $values['type']);
    $selectedHolding = old('holding', $values['holding'] ?? null);
    $selectedFrom = old('from', $values['from'] ?? null);
    $selectedTo = old('to', $values['to'] ?? null);
    $selectedCategory = old('category_id', $transaction?->category_id);
    $splitOn = (bool) old('split', $values['split'] ?? false);
    $splitRows = array_values((array) old('splits', $values['splits'] ?? []));
    while (count($splitRows) < 3) {
        $splitRows[] = ['category_id' => null, 'amount' => null, 'note' => null];
    }
    $duplicates = session('duplicates', []);
    $title = $editing ? 'Edit '.$transaction->reference : ($isRefund ? 'Record a refund' : 'Add transaction');
    $crumbs = array_filter([
        ['label' => 'Transactions', 'href' => route('workspace.transactions.index')],
        $isRefund && ! $editing ? ['label' => $original->reference, 'href' => route('workspace.transactions.show', $original->reference)] : null,
        $editing ? ['label' => $transaction->reference, 'href' => route('workspace.transactions.show', $transaction->reference)] : null,
        ['label' => $editing ? 'Edit' : ($isRefund ? 'Refund' : 'New')],
    ]);
    $cancel = $editing ? route('workspace.transactions.show', $transaction->reference) : ($isRefund ? route('workspace.transactions.show', $original->reference) : route('workspace.transactions.index'));
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="$crumbs"
        :subtitle="$isRefund ? 'A refund lowers your expenses in the month you receive it. The original expense stays as it was.' : 'Amounts are in Indian Rupees. Only completed entries change balances.'" />

    @if (! $hasHoldings && ! $editing)
        <x-alert tone="warning">You have no active account yet. <a href="{{ route('workspace.accounts.create') }}">Add an account</a> first: every transaction is paid from or received into one.</x-alert>
    @endif

    @if ($reconciled !== [])
        @php $done = collect($reconciled)->firstWhere('status', 'completed'); @endphp
        <x-alert :tone="$done ? 'warning' : 'info'">
            @if ($done)
                This entry is part of a completed reconciliation (statement of {{ \App\View\Display::date($done['statement_date']) }}). Changing its amount, date, account or status will stop that reconciliation matching its statement.
            @else
                This entry is ticked in a reconciliation that is still in progress.
            @endif
        </x-alert>
    @endif

    <form method="POST" action="{{ $editing ? route('workspace.transactions.update', $transaction->reference) : route('workspace.transactions.store') }}" novalidate data-warn-unsaved data-txn-form>
        @csrf
        @if ($editing) @method('PUT') @endif

        @if ($duplicates)
            <div class="pmm-duplicate-warning mb-3" role="alert">
                <div class="d-flex gap-2 align-items-start">
                    <i class="icon-copy text-warning fs-lg" aria-hidden="true"></i>
                    <div class="flex-grow-1">
                        <strong>This looks like {{ count($duplicates) === 1 ? 'an entry' : 'entries' }} you already recorded.</strong>
                        <div class="fs-sm text-muted mb-2">Same type, amount, account or card and payee within 24 hours. Check before saving; nothing has been saved yet.</div>
                        <ul class="list-unstyled mb-2 fs-sm">
                            @foreach ($duplicates as $match)
                                <li class="d-flex flex-wrap gap-2 py-1">
                                    <a class="ref" href="{{ route('workspace.transactions.show', $match['reference']) }}" target="_blank" rel="noopener">{{ $match['reference'] }}</a>
                                    <span>{{ \App\View\Display::dateTime($match['occurred_at']) }}</span>
                                    <span>{{ \App\Support\Money::format($match['amount']) }}</span>
                                    @if ($match['description'])<span class="text-muted">{{ $match['description'] }}</span>@endif
                                </li>
                            @endforeach
                        </ul>
                        <div class="d-flex flex-wrap gap-2">
                            <x-button type="submit" name="confirm_duplicate" value="1" variant="default" icon="icon-check">It's not a duplicate — save anyway</x-button>
                            <x-button :href="$cancel" variant="plain">Don't save</x-button>
                        </div>
                    </div>
                </div>
            </div>
            @if (old('after'))<input type="hidden" name="after" value="{{ old('after') }}">@endif
        @endif

        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Details">
                    @if ($isRefund)
                        <input type="hidden" name="type" value="refund">
                        <input type="hidden" name="refund_of" value="{{ $original->reference }}">
                        <div class="pmm-refund-of mb-3">
                            <div class="fs-sm text-muted">Refund of</div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <a class="ref" href="{{ route('workspace.transactions.show', $original->reference) }}">{{ $original->reference }}</a>
                                <span class="fw-semibold">{{ $original->description ?: 'Expense' }}</span>
                                <span class="text-muted">· {{ \App\View\Display::dateTime($original->occurred_at) }}</span>
                            </div>
                            <dl class="pmm-refund-figures mb-0">
                                <div><dt>Expense</dt><dd>{{ \App\Support\Money::format((string) $original->amount) }}</dd></div>
                                <div><dt>Refunded{{ $editing ? ' (other refunds and this one)' : ' so far' }}</dt><dd>{{ \App\Support\Money::format($refundState['refunded']) }}</dd></div>
                                <div><dt>Can still refund</dt><dd>{{ \App\Support\Money::format($refundState['refundable']) }}</dd></div>
                            </dl>
                            <x-form.error name="refund_of" />
                        </div>
                    @else
                        <div class="mb-3">
                            <x-form.label :required="true">Type</x-form.label>
                            <div><x-segmented name="type" label="Transaction type" :value="$type" :options="['expense' => 'Expense', 'income' => 'Income', 'transfer' => 'Transfer']" /></div>
                            <x-form.error name="type" />
                        </div>
                    @endif
                    <div class="row g-3 mb-3">
                        <x-form.currency name="amount" label="Amount" :value="$editing ? (string) $transaction->amount : ($values['amount'] ?? null)" :required="true" col="col-md-6" data-split-total />
                        <x-form.input type="datetime-local" name="occurred_at" label="{{ $isRefund ? 'Received on' : 'Happened on' }}" :value="$values['occurred_at']" :required="true" col="col-md-6" help="Your local date and time." />
                    </div>

                    @if ($isRefund)
                        <x-form.select name="holding" data-searchable label="Refunded to" :required="true" placeholder="Choose an account or card" :value="$selectedHolding"
                            help="Usually the card or account that paid. It can be another of your accounts or cards.">
                            @foreach ($holdingGroups as $group => $options)
                                @if ($options)
                                    <optgroup label="{{ $group }}">
                                        @foreach ($options as $option)
                                            <option value="{{ $option['value'] }}" @selected($selectedHolding === $option['value'])>{{ $option['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </x-form.select>
                        <div class="mb-3">
                            <div class="form-label">Category</div>
                            <div class="fs-sm">
                                @if ($original->is_split)
                                    Shared across {{ $original->splits->map(fn ($s) => $s->category?->name)->filter()->join(', ', ' and ') }} in the same proportions as the expense.
                                @else
                                    {{ $original->category ? ($original->category->parent ? $original->category->parent->name.' › ' : '').$original->category->name : '—' }} (the expense's category)
                                @endif
                            </div>
                        </div>
                    @else
                        <div data-show-for="expense income">
                            <x-form.select name="holding" data-searchable label="Paid from / received in" :required="true" placeholder="Choose an account or card" :value="$selectedHolding"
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

                            <x-form.check type="switch" name="split" label="Split across categories" :checked="$splitOn" data-split-toggle
                                help="For example one supermarket bill: part groceries, part household." />

                            <div data-split-off>
                                <x-form.select name="category_id" data-searchable label="Category" :required="true" placeholder="Choose a category" :value="$selectedCategory" data-category-select>
                                    @foreach ($categoryOptions as $option)
                                        <option value="{{ $option['value'] }}" data-kind="{{ $option['kind'] }}" @selected($selectedCategory === $option['value'])>{{ $option['label'] }}</option>
                                    @endforeach
                                </x-form.select>
                            </div>

                            <div class="pmm-split mb-3" data-split-on>
                                <div class="pmm-split-head">
                                    <span class="form-label mb-0">Split <span class="text-danger" aria-hidden="true">*</span></span>
                                    <span class="fs-sm" data-split-remaining aria-live="polite"></span>
                                </div>
                                <div class="pmm-split-rows" data-split-rows>
                                    @foreach ($splitRows as $i => $row)
                                        @include('workspace.transactions._split-row', ['i' => $i, 'row' => (array) $row])
                                    @endforeach
                                </div>
                                <template data-split-template>
                                    @include('workspace.transactions._split-row', ['i' => '__INDEX__', 'row' => ['category_id' => null, 'amount' => null, 'note' => null]])
                                </template>
                                <button type="button" class="btn btn-plain btn-sm mt-1" data-split-add hidden><i class="icon-plus" aria-hidden="true"></i> Add a part</button>
                                <x-form.error name="splits" />
                                <div class="form-text">At least two parts. They must add up exactly to the amount; blank rows are ignored.</div>
                            </div>

                            @can('categories.create')
                                <p class="fs-sm mt-n2"><a href="{{ route('workspace.categories.create', ['kind' => $type === 'income' ? 'income' : 'expense']) }}" target="_blank" rel="noopener">Add a category</a> (opens in a new tab)</p>
                            @endcan
                        </div>

                        <div class="row g-3 mb-3" data-show-for="transfer">
                            <x-form.select name="from" data-searchable label="From account" :required="true" placeholder="Choose an account" :value="$selectedFrom" col="col-md-6">
                                @foreach ($holdingGroups['Accounts'] as $option)
                                    <option value="{{ $option['value'] }}" @selected($selectedFrom === $option['value'])>{{ $option['label'] }}</option>
                                @endforeach
                            </x-form.select>
                            <x-form.select name="to" data-searchable label="To" :required="true" placeholder="Choose an account or card" :value="$selectedTo" col="col-md-6"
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
                    @endif

                    <x-form.input name="description" label="Description" :value="$transaction?->description ?? ($values['description'] ?? null)" maxlength="255" placeholder="For example: Weekly groceries" />
                    <x-form.textarea name="notes" label="Notes" :value="$transaction?->notes" rows="3" />
                    <x-form.input name="tags" label="Tags" :value="old('tags', $values['tags'] ?? '')" maxlength="700" placeholder="trip, office, gift" help="Optional labels, separated by commas. Tags never change balances or totals." />
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="More">
                    <x-form.select name="status" label="Status" :options="\App\Services\Finance\TransactionTypeRules::STATUSES" :value="old('status', $values['status'])" :placeholder="null" :required="true" />
                    <x-form.select name="contact_id" data-searchable label="Payee or payer" :options="$contactOptions" :value="$transaction?->contact_id ?? ($values['contact_id'] ?? null)" placeholder="None" />
                    <div @unless ($isRefund) data-show-for="expense income" @endunless>
                        <x-form.select name="payment_method_id" data-searchable label="Payment method" :options="$methodOptions" :value="$transaction?->payment_method_id ?? ($values['payment_method_id'] ?? null)" placeholder="Not recorded" />
                    </div>
                    @if ($editing)
                        <dl class="pmm-meta fs-sm mb-0">
                            <dt>Reference</dt><dd><span class="ref">{{ $transaction->reference }}</span></dd>
                            <dt>Recorded on</dt><dd>{{ \App\View\Display::dateTime($transaction->created_at) }}</dd>
                        </dl>
                        <p class="fs-sm text-muted mt-3 mb-0">Your changes are added to this entry's correction history.</p>
                    @endif
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            @unless ($editing || $isRefund)
                <x-button type="submit" variant="default" name="after" value="another" icon="icon-plus">Save and add another</x-button>
            @endunless
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : ($isRefund ? 'Save refund' : 'Save') }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
