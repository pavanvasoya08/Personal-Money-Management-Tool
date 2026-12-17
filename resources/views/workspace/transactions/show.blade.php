{{--
    Transaction details (prototype: detail page). "Happened on" is the user-entered occurrence; "Recorded on"
    and "Last changed" are set by the system. They are never substituted for each other. Phase 7 adds the split
    parts, refunds, reconciliation status and the correction history (owner only; values as they were saved).
--}}
@php
    $t = $transaction;
    $type = $t->type->value;
    $catLabel = fn ($c) => $c ? ($c->parent ? $c->parent->name.' › ' : '').$c->name.($c->trashed() ? ' (deleted)' : '') : '—';
    $canRefund = $type === 'expense' && $t->status->value === 'completed' && $refundState && \App\Support\Money::compare($refundState['refundable'], '0') > 0;
    $done = collect($reconciled)->firstWhere('status', 'completed');
    $belongsTo = \App\Services\Obligations\ObligationLinks::ownerOf($t);
    $onlyWithOwner = \App\Services\Obligations\ObligationLinks::deletableOnlyWithOwner($t);
    $occurrenceRule = $t->recurring_occurrence_id ? \Illuminate\Support\Facades\DB::table('recurring_occurrences as o')->join('recurring_rules as r', 'r.id', '=', 'o.recurring_rule_id')
        ->where('o.id', $t->recurring_occurrence_id)->first(['r.reference', 'r.name', 'o.due_date']) : null;
@endphp
<x-layouts.app :title="$t->reference">
    <x-page-header :title="$t->description ?: $t->type->label()" :breadcrumbs="[['label' => 'Transactions', 'href' => route('workspace.transactions.index')], ['label' => $t->reference]]">
        <x-slot:actions>
            @if ($canRefund)
                @can('transactions.create')<x-button :href="route('workspace.transactions.create', ['refund_of' => $t->reference])" variant="default" icon="icon-rotate-ccw">Record a refund</x-button>@endcan
            @endif
            @if ($belongsTo === null)
                @can('transactions.edit')<x-button :href="route('workspace.transactions.edit', $t->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @endif
            @if ($onlyWithOwner === null)
                @can('transactions.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-txn">Delete</x-button>@endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-section>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <x-txn-type-badge :type="$t->type" />
                    <x-status-badge :status="$t->status" />
                    @if ($t->is_split)<x-badge tone="neutral" icon="icon-split">Split</x-badge>@endif
                    @if ($done)<x-badge tone="success" icon="icon-square-check">Reconciled</x-badge>@endif
                    @if ($t->duplicate_warning_overridden)<x-badge tone="neutral" icon="icon-copy">Saved despite a duplicate warning</x-badge>@endif
                    <span class="ref ms-auto">{{ $t->reference }}</span>
                </div>
                <div class="mb-3"><x-money :amount="(string) $t->amount" :type="$t->type" size="lg" /></div>
                @if ($belongsTo)
                    <x-alert tone="info">This entry belongs to {{ $belongsTo }}. {{ $onlyWithOwner ? 'It changes, and goes to the Recycle Bin, only together with it.' : 'To correct it, delete it here and record the payment again there.' }}
                        @if (in_array($type, ['obligation_out', 'obligation_in'], true)) Only its interest{{ $type === 'obligation_out' ? ' and fees count as expense' : ' counts as income' }}; the principal never does.@endif</x-alert>
                @endif
                @if ($occurrenceRule)
                    <x-alert tone="secondary">Confirmed from the recurring transaction <a class="ref" href="{{ route('workspace.recurring.show', $occurrenceRule->reference) }}">{{ $occurrenceRule->reference }}</a> ({{ $occurrenceRule->name }}), due {{ \App\View\Display::calendarDate((string) $occurrenceRule->due_date) }}.</x-alert>
                @endif
                @if ($t->status->value === 'completed')
                    {{-- UX-014: what this entry did to balances, in words (display only; BalanceService does the work). --}}
                    @php
                        $amt = \App\Support\Money::format((string) $t->amount);
                        $effects = [];
                        // Same sides as BalanceService: income, refunds and expenses keep their account or card in the
                        // source columns; only a transfer has a destination. Loan / EMI entries are explained above.
                        $credit = fn ($card) => $card && $card->card_type === 'credit';
                        $add = function ($account, $card) use (&$effects, $amt, $credit): void {
                            if ($account) { $effects[] = 'Added '.$amt.' to '.$account->name; }
                            elseif ($credit($card)) { $effects[] = 'Lowered the outstanding on '.$card->name.' by '.$amt; }
                            elseif ($card) { $effects[] = 'Added '.$amt.' to the balance of '.$card->name; }
                        };
                        $take = function ($account, $card) use (&$effects, $amt, $credit): void {
                            if ($account) { $effects[] = 'Took '.$amt.' out of '.$account->name; }
                            elseif ($credit($card)) { $effects[] = 'Raised the outstanding on '.$card->name.' by '.$amt; }
                            elseif ($card) { $effects[] = 'Took '.$amt.' from the balance of '.$card->name; }
                        };
                        match ($type) {
                            'income', 'refund' => $add($t->sourceAccount, $t->sourceCard),
                            'expense' => $take($t->sourceAccount, $t->sourceCard),
                            'transfer' => [$take($t->sourceAccount, $t->sourceCard), $add($t->destinationAccount, $t->destinationCard)],
                            default => null,
                        };
                        $inTotals = match ($type) {
                            'income' => 'It counts as income for '.\App\View\Display::monthYear($t->occurred_at).'.',
                            'expense' => 'It counts as an expense for '.\App\View\Display::monthYear($t->occurred_at).'.',
                            'refund' => 'It lowers your expenses for '.\App\View\Display::monthYear($t->occurred_at).', the month it arrived.',
                            'transfer' => 'A transfer moves your own money: it is never income or expense.',
                            default => null,
                        };
                    @endphp
                    @if ($effects)
                        <p class="pmm-effect mb-3"><i class="icon-info me-1" aria-hidden="true"></i>{{ implode('; ', $effects) }}. {{ $inTotals }}</p>
                    @endif
                @endif
                @if ($t->status->value !== 'completed')
                    <x-alert tone="warning">This entry is {{ strtolower($t->status->label()) }}: it does not change any balance or total{{ $t->status->value === 'pending' ? ' until it is completed' : '' }}.</x-alert>
                @endif
                <dl class="pmm-meta row mb-0">
                    <dt class="col-sm-4">{{ $type === 'refund' ? 'Received on' : 'Happened on' }}</dt><dd class="col-sm-8">{{ \App\View\Display::dateTime($t->occurred_at) }}</dd>
                    @if ($type === 'transfer')
                        <dt class="col-sm-4">From → to</dt><dd class="col-sm-8"><x-txn.holding :transaction="$t" /></dd>
                    @else
                        <dt class="col-sm-4">{{ match ($type) { 'income' => 'Received in', 'refund' => 'Refunded to', default => 'Paid from' } }}</dt><dd class="col-sm-8"><x-txn.holding :transaction="$t" /></dd>
                        @if ($type === 'refund')
                            <dt class="col-sm-4">Refund of</dt>
                            <dd class="col-sm-8">
                                @if ($t->refundOf && ! $t->refundOf->trashed())
                                    <a class="ref" href="{{ route('workspace.transactions.show', $t->refundOf->reference) }}">{{ $t->refundOf->reference }}</a> {{ $t->refundOf->description }}
                                @elseif ($t->refundOf)
                                    <span class="ref">{{ $t->refundOf->reference }}</span> (in the Recycle Bin)
                                @endif
                            </dd>
                        @endif
                        @unless ($t->is_split)
                            <dt class="col-sm-4">Category</dt><dd class="col-sm-8">{{ $catLabel($t->category) }}</dd>
                        @endunless
                    @endif
                    <dt class="col-sm-4">Payee or payer</dt><dd class="col-sm-8">{{ $t->contact ? $t->contact->name.($t->contact->trashed() ? ' (deleted)' : '') : '—' }}</dd>
                    @if ($type !== 'transfer')
                        <dt class="col-sm-4">Payment method</dt><dd class="col-sm-8">{{ $t->paymentMethod?->name ?? '—' }}</dd>
                    @endif
                    <dt class="col-sm-4">Tags</dt><dd class="col-sm-8">@forelse ($tags as $tag)<a href="{{ route('workspace.transactions.index', ['tag' => $tag]) }}" class="me-1"><x-badge tone="neutral" icon="icon-tag">{{ $tag }}</x-badge></a>@empty — @endforelse</dd>
                    <dt class="col-sm-4">Notes</dt><dd class="col-sm-8" style="white-space: pre-line">{{ $t->notes ?: '—' }}</dd>
                </dl>
            </x-section>

            @if ($t->is_split)
                <x-section title="Split across categories" class="mt-3">
                    <div class="table-responsive">
                        <table class="table pmm-table-plain mb-0">
                            <thead><tr><th scope="col">Category</th><th scope="col">Note</th><th scope="col" class="text-end">Amount</th></tr></thead>
                            <tbody>
                                @foreach ($t->splits as $part)
                                    <tr><td>{{ $catLabel($part->category) }}</td><td class="text-muted">{{ $part->note ?: '—' }}</td><td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $part->amount) }}</td></tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row" colspan="2">Total</th><td class="text-end fw-semibold">{{ \App\Support\Money::format((string) $t->amount) }}</td></tr></tfoot>
                        </table>
                    </div>
                    <p class="fs-sm text-muted mt-2 mb-0">
                        Counted once at {{ \App\Support\Money::format((string) $t->amount) }} in totals and balances; categories use the parts.
                        @if ($type === 'refund') Shared in the same proportions as the expense. @endif
                    </p>
                </x-section>
            @endif

            @if ($type === 'expense' && ($t->refunds->isNotEmpty() || $canRefund))
                <x-section title="Refunds" class="mt-3">
                    @if ($t->refunds->isEmpty())
                        <p class="text-muted mb-0">No refunds recorded. If money comes back for this expense, record it as a refund: it lowers expenses in the month you receive it.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table pmm-table-plain mb-2">
                                <thead><tr><th scope="col">Received on</th><th scope="col">Reference</th><th scope="col">Status</th><th scope="col" class="text-end">Amount</th></tr></thead>
                                <tbody>
                                    @foreach ($t->refunds as $refund)
                                        <tr>
                                            <td class="text-nowrap">{{ \App\View\Display::dateTime($refund->occurred_at) }}</td>
                                            <td>@if ($refund->trashed())<span class="ref">{{ $refund->reference }}</span> <span class="text-muted">(Recycle Bin)</span>@else<a class="ref" href="{{ route('workspace.transactions.show', $refund->reference) }}">{{ $refund->reference }}</a>@endif</td>
                                            <td><x-status-badge :status="$refund->status" /></td>
                                            <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $refund->amount) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <dl class="pmm-refund-figures mb-0">
                            <div><dt>Refunded</dt><dd>{{ \App\Support\Money::format($refundState['refunded']) }}</dd></div>
                            <div><dt>Can still refund</dt><dd>{{ \App\Support\Money::format($refundState['refundable']) }}</dd></div>
                        </dl>
                    @endif
                </x-section>
            @endif

            <x-section title="Correction history" class="mt-3">
                @if ($corrections->isEmpty())
                    <p class="text-muted mb-0">No history yet.</p>
                @else
                    <ol class="pmm-history">
                        @foreach ($corrections as $entry)
                            @php
                                $fields = json_decode((string) $entry->changed_fields, true) ?: [];
                                $old = json_decode((string) $entry->old_values, true) ?: [];
                                $new = json_decode((string) $entry->new_values, true) ?: [];
                                $verb = ['created' => 'Recorded', 'updated' => 'Edited', 'deleted' => 'Moved to the Recycle Bin', 'restored' => 'Restored', 'permanently_deleted' => 'Deleted permanently'][$entry->action] ?? ucfirst($entry->action);
                            @endphp
                            <li class="pmm-history-item">
                                <div class="pmm-history-head">
                                    <span class="fw-semibold">{{ $verb }}</span>
                                    <span class="text-muted fs-sm">{{ \App\View\Display::dateTime($entry->created_at) }}{{ $entry->actor_id === auth()->id() ? ' · by you' : '' }}</span>
                                </div>
                                @if ($entry->action === 'updated' && $fields)
                                    <dl class="pmm-history-changes">
                                        @foreach ($fields as $field)
                                            <div>
                                                <dt>{{ \App\Services\Finance\CorrectionHistory::FIELDS[$field] ?? $field }}</dt>
                                                <dd><x-txn.history-value :field="$field" :value="$old[$field] ?? null" class="pmm-history-old" /> <i class="icon-arrow-right text-muted" aria-hidden="true"></i><span class="visually-hidden">changed to</span> <x-txn.history-value :field="$field" :value="$new[$field] ?? null" /></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                    <p class="fs-sm text-muted mb-0">History is kept for 8 years and cannot be edited.</p>
                @endif
            </x-section>
            @include('workspace._related', ['type' => 'transaction', 'record' => $transaction])
        </div>
        <div class="col-lg-4">
            <x-section title="Record">
                <dl class="pmm-meta mb-0 fs-sm">
                    <dt>Reference</dt><dd><span class="ref">{{ $t->reference }}</span></dd>
                    <dt>Recorded on</dt><dd>{{ \App\View\Display::dateTime($t->created_at) }}</dd>
                    <dt>Last changed</dt><dd>{{ \App\View\Display::dateTime($t->updated_at) }}</dd>
                    @if ($reconciled !== [])
                        <dt>Reconciliation</dt>
                        <dd>
                            @foreach ($reconciled as $r)
                                @can('reconciliation.view')
                                    <a href="{{ route('workspace.reconciliations.show', $r['id']) }}">Statement of {{ \App\View\Display::date($r['statement_date']) }}</a>
                                @else
                                    Statement of {{ \App\View\Display::date($r['statement_date']) }}
                                @endcan
                                <span class="text-muted">· {{ $r['status'] === 'completed' ? 'completed' : 'in progress' }}</span><br>
                            @endforeach
                        </dd>
                    @endif
                </dl>
            </x-section>
        </div>
    </div>

    @can('transactions.delete')
        <x-slot:drawers>
            <x-confirm-modal id="delete-txn" :title="'Delete '.$t->reference.'?'" :action="route('workspace.transactions.destroy', $t->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">It stops counting in balances and totals. You can restore it from the Recycle Bin view of Transactions.</x-confirm-modal>
        </x-slot:drawers>
    @endcan
</x-layouts.app>
