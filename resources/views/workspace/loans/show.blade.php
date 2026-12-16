{{--
    One loan: what was lent or borrowed, what is repaid and outstanding, the repayment form, write-off and the
    payment history (every linked transaction with its principal, interest and fee parts).
--}}
@php
    $l = $loan;
    $f = $figures;
    $lent = $l->direction === 'lent';
    $canEdit = auth()->user()->can('update', $l);
    $open = ! in_array($f['status'], ['settled', 'written_off'], true);
    $purposes = ['disbursement' => $lent ? 'Lent' : 'Borrowed', 'repayment' => 'Repayment', 'settlement' => 'Final repayment'];
@endphp
<x-layouts.app :title="$l->reference">
    <x-page-header :title="($lent ? 'Lent to ' : 'Borrowed from ').$l->contact?->name" :breadcrumbs="[['label' => 'Lending and borrowing', 'href' => route('workspace.loans.index')], ['label' => $l->reference]]"
        :subtitle="\App\View\Display::dateTime($l->occurred_at).($l->due_date ? ' · due '.\App\View\Display::calendarDate($l->due_date->format('Y-m-d')) : '')">
        <x-slot:actions>
            @can('loans.edit')<x-button :href="route('workspace.loans.edit', $l->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @can('loans.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-loan">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($f['status'] === 'written_off')
        <x-alert tone="secondary">Written off on {{ \App\View\Display::dateTime($f['write_off']->occurred_at) }} (<a class="ref" href="{{ route('workspace.transactions.show', $f['write_off']->reference) }}">{{ $f['write_off']->reference }}</a>): {{ \App\Support\Money::format((string) $f['write_off']->amount) }} recorded as {{ $lent ? 'an expense (Loans Written Off)' : 'income (Debt Forgiven)' }}.</x-alert>
    @elseif ($f['overdue'])
        <x-alert tone="danger">This loan is past its due date and not settled.</x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card :label="$lent ? 'Lent' : 'Borrowed'" icon="icon-hand-coins" tone="primary"><x-money :amount="$f['principal']" /><x-slot:foot>{{ \App\Services\Obligations\LoanManager::INTEREST_TYPES[$l->interest_type] }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Interest due" icon="icon-percent" tone="info">@if ($f['interest_known'])<x-money :amount="$f['interest_due']" />@else<span class="text-muted">As entered</span>@endif<x-slot:foot>{{ $f['interest_known'] ? 'Amount due '.\App\Support\Money::format($f['amount_due']) : 'No due date: enter interest with each repayment' }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Repaid" icon="icon-circle-check" tone="income"><x-money :amount="$f['repaid']" /><x-slot:foot><x-progress :value="(int) $f['progress']" :text="$f['progress'].'%'" label="Share repaid" /></x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Outstanding" icon="icon-scale" tone="warning"><x-money :amount="$f['outstanding']" /><x-slot:foot>Principal {{ \App\Support\Money::format($f['outstanding_principal']) }}</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3">
        @if ($canEdit && $open)
            <div class="col-lg-5">
                <x-section :title="$lent ? 'Record money received back' : 'Record a repayment'">
                    <form method="POST" action="{{ route('workspace.loans.repay', $l->reference) }}" novalidate data-obligation-form>
                        @csrf
                        @include('workspace._duplicate-warning', ['cancel' => route('workspace.loans.show', $l->reference)])
                        <div class="row g-3">
                            <x-form.currency name="amount" label="Amount" :value="old('amount', $f['outstanding'])" :required="true" col="col-sm-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" />
                        </div>
                        <x-form.select name="account" :label="$lent ? 'Received into' : 'Paid from'" :options="$accounts" :required="true" placeholder="Choose an account" />
                        <details class="mb-3" @if ($errors->hasAny(['principal_part', 'interest_part', 'fee_part']) || old('principal_part')) open @endif>
                            <summary class="fs-sm">Enter the split yourself</summary>
                            <p class="fs-sm text-muted mt-2">Leave empty to apply interest first ({{ \App\Support\Money::format($f['interest_left']) }} still due), then principal.</p>
                            <div class="row g-3">
                                <x-form.currency name="principal_part" label="Principal" col="col-sm-4" />
                                <x-form.currency name="interest_part" label="Interest" col="col-sm-4" />
                                @unless ($lent)<x-form.currency name="fee_part" label="Late fee" col="col-sm-4" />@endunless
                            </div>
                        </details>
                        <x-form.textarea name="notes" label="Notes" rows="2" />
                        <x-button type="submit" icon="icon-check" data-loading-text="Saving…">Save</x-button>
                    </form>
                </x-section>
                @if (\App\Support\Money::compare($f['outstanding_principal'], '0') > 0)
                    <x-section title="Write off" class="mt-3">
                        <p class="fs-sm text-muted">If this money will never be {{ $lent ? 'repaid' : 'paid back' }}, write off the {{ \App\Support\Money::format($f['outstanding_principal']) }} of principal left. It is recorded as {{ $lent ? 'an expense (Loans Written Off)' : 'income (Debt Forgiven)' }} and no account balance changes.</p>
                        <x-button variant="outline-danger" icon="icon-ban" data-bs-toggle="modal" data-bs-target="#write-off">Write off…</x-button>
                    </x-section>
                @endif
            </div>
        @endif
        <div class="{{ $canEdit && $open ? 'col-lg-7' : 'col-12' }}">
            <x-section title="Payment history">
                <div class="table-responsive">
                    <table class="table pmm-table pmm-table-plain mb-0">
                        <thead><tr><th scope="col">When</th><th scope="col">Entry</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Principal</th><th scope="col" class="text-end">Interest</th><th scope="col" class="text-end">Fee</th></tr></thead>
                        <tbody>
                            @foreach ($history as $h)
                                <tr>
                                    <td class="text-nowrap">{{ \App\View\Display::dateTime((string) $h->occurred_at) }}</td>
                                    <td><span class="pmm-cell-title">{{ $purposes[$h->purpose] ?? ucfirst($h->purpose) }}</span><div class="pmm-cell-sub"><a class="ref" href="{{ route('workspace.transactions.show', $h->reference) }}">{{ $h->reference }}</a>@if ($h->status !== 'completed') · {{ ucfirst($h->status) }}@endif</div></td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->amount_applied) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->principal_part) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->interest_part) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->fee_part) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>
            <x-section title="Details" class="mt-3">
                <dl class="pmm-kv mb-0">
                    <dt>Reference</dt><dd class="ref">{{ $l->reference }}</dd>
                    <dt>Status</dt><dd><x-status-badge :status="$f['status']" :label="\App\Services\Obligations\LoanManager::STATUSES[$f['status']]" /></dd>
                    <dt>Person</dt><dd>{{ $l->contact?->name }}</dd>
                    @if ($l->interest_type === 'simple')<dt>Rate</dt><dd>{{ rtrim(rtrim((string) $l->interest_rate_annual, '0'), '.') }}% a year</dd>@endif
                    @if ($l->notes)<dt>Notes</dt><dd style="white-space: pre-line">{{ $l->notes }}</dd>@endif
                </dl>
            </x-section>
        </div>
    </div>

    <x-slot:drawers>
        @can('loans.delete')
            <x-confirm-modal id="delete-loan" :title="'Delete '.$l->reference.'?'" :action="route('workspace.loans.destroy', $l->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">The loan and all its entries (the money lent or borrowed, repayments, write-off) go to the Recycle Bin together, and balances are worked out again. You can restore them together.</x-confirm-modal>
        @endcan
        @if ($canEdit && $open)
            <div class="modal fade" id="write-off" tabindex="-1" aria-labelledby="write-off-title" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                    <form method="POST" action="{{ route('workspace.loans.write-off', $l->reference) }}" novalidate>
                        @csrf
                        <div class="modal-header"><h2 class="modal-title fs-5" id="write-off-title">Write off {{ \App\Support\Money::format($f['outstanding_principal']) }}?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                        <div class="modal-body">
                            <p class="fs-sm">This closes the loan without a payment. The principal left becomes {{ $lent ? 'an expense in Loans Written Off' : 'income in Debt Forgiven' }}. Interest never received or paid is not counted.</p>
                            <x-form.input type="datetime-local" name="occurred_at" label="Write-off date" :value="$now" :required="true" />
                        </div>
                        <div class="modal-footer"><x-button variant="default" data-bs-dismiss="modal">Cancel</x-button><x-button type="submit" variant="danger" icon="icon-ban">Write off</x-button></div>
                    </form>
                </div></div>
            </div>
        @endif
    </x-slot:drawers>
    @include('workspace._related', ['type' => 'loan', 'record' => $loan])
</x-layouts.app>
