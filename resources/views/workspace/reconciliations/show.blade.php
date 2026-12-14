{{--
    Reconciliation work screen (MRD Part 15). In progress: edit the statement details and tick the entries that
    appear on the statement; the figures update as you tick (the server works them out again on save). It can be
    completed only when the difference is ₹0.00. Completed: a read-only record of what was ticked.

    For a credit card the figures are the amount owed: purchases add, refunds and payments subtract.
--}}
@php
    $r = $reconciliation;
    $inProgress = $r->status === 'in_progress';
    $last4 = $isCard ? $holding->card_last4 : $holding->account_number_last4;
    $name = $holding->name.($last4 ? ' ••'.$last4 : '').($holding->trashed() ? ' (deleted)' : '');
    $owed = $isCard && $holding->card_type === 'credit';
    $balanced = \App\Support\Money::compare($figures['difference'], '0') === 0;
    $canEdit = $inProgress && auth()->user()->can('update', $r);
@endphp
<x-layouts.app :title="'Reconcile '.$holding->name">
    <x-page-header :title="'Reconcile '.$name" :breadcrumbs="[['label' => 'Reconciliation', 'href' => route('workspace.reconciliations.index')], ['label' => \App\View\Display::date($r->statement_date->format('Y-m-d'))]]"
        :subtitle="$owed ? 'Figures are the amount owed on the card: purchases add, refunds and payments subtract.' : 'Money in adds, money out subtracts.'">
        <x-slot:actions>
            @if ($inProgress)
                @can('delete', $r)<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-rec">Delete</x-button>@endcan
            @endif
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3 mb-3" data-rec-figures data-start="{{ $figures['start'] }}">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Starting balance" icon="icon-flag" tone="primary"><span>{{ \App\Support\Money::format($figures['start']) }}</span><x-slot:foot>Last completed statement, or the opening balance</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Statement balance" icon="icon-file-text" tone="primary"><span data-rec-statement-figure>{{ \App\Support\Money::format($figures['statement']) }}</span><x-slot:foot>As on {{ \App\View\Display::date($r->statement_date->format('Y-m-d')) }}</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Cleared balance" icon="icon-square-check" tone="income"><span data-rec-cleared>{{ \App\Support\Money::format($figures['cleared']) }}</span><x-slot:foot><span data-rec-count>{{ $figures['ticked'] }}</span> ticked</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Difference" icon="icon-scale" :tone="$balanced ? 'income' : 'expense'"><span data-rec-difference @class(['text-danger' => ! $balanced])>{{ \App\Support\Money::format($figures['difference'], true) }}</span><x-slot:foot>Must be ₹0.00 to complete</x-slot:foot></x-stat-card></div>
    </div>

    @if (! $inProgress)
        <x-alert tone="success">Completed on {{ \App\View\Display::dateTime($r->completed_at) }}. These entries matched the statement; it is kept as a record and cannot be changed.</x-alert>
    @endif

    @if ($canEdit)
        <form method="POST" action="{{ route('workspace.reconciliations.update', $r->id) }}" novalidate data-rec-form>
            @csrf
            @method('PUT')
            <x-section title="Statement details">
                <div class="row g-3">
                    <x-form.input type="date" name="statement_date" label="Statement date" :value="$r->statement_date->format('Y-m-d')" :required="true" col="col-md-6"
                        help="Changing it changes which entries are listed after you save." />
                    <x-form.currency name="statement_closing_balance" label="Closing balance on the statement" :value="(string) $r->statement_closing_balance" :required="true" col="col-md-6" data-rec-statement />
                </div>
            </x-section>
    @endif

    <x-section :title="$inProgress ? 'Tick what appears on the statement' : 'Ticked entries'" class="mt-3"
        :subtitle="$inProgress ? 'Completed entries up to the statement date that are not in an earlier completed reconciliation.' : null">
        <x-form.error name="cleared" />
        @if ($entries->isEmpty())
            <x-state kind="empty" icon="icon-list-checks" title="No entries to tick">
                {{ $inProgress ? 'There are no completed entries for this '.($isCard ? 'card' : 'account').' up to the statement date that still need ticking.' : 'Nothing was ticked.' }}
            </x-state>
        @else
            <div class="table-responsive">
                <table class="table pmm-table pmm-rec-table mb-0">
                    <thead>
                        <tr>
                            @if ($canEdit)
                                <th scope="col" class="col-check"><input type="checkbox" class="form-check-input" data-rec-all aria-label="Tick all entries"></th>
                            @endif
                            <th scope="col">Date</th>
                            <th scope="col">Description</th>
                            <th scope="col">Type</th>
                            <th scope="col" class="text-end">{{ $owed ? 'Change to amount owed' : 'In / out' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $e)
                            <tr @class(['is-ticked' => $e->ticked])>
                                @if ($canEdit)
                                    <td class="col-check">
                                        <input type="checkbox" class="form-check-input" name="cleared[]" value="{{ $e->id }}" id="rec-{{ $e->id }}"
                                            data-rec-tick data-signed="{{ $e->signed }}" @checked(in_array($e->id, (array) old('cleared', $entries->where('ticked', true)->pluck('id')->all()), true))
                                            aria-label="Appears on the statement: {{ $e->reference }}">
                                    </td>
                                @endif
                                <td class="text-nowrap">{{ \App\View\Display::dateTime($e->occurred_at) }}</td>
                                <td>
                                    <label for="rec-{{ $e->id }}" class="pmm-cell-title mb-0">{{ $e->description ?: \App\Enums\TransactionType::from($e->type)->label() }}</label>
                                    <div class="pmm-cell-sub"><a class="ref" href="{{ route('workspace.transactions.show', $e->reference) }}">{{ $e->reference }}</a></div>
                                </td>
                                <td><x-txn-type-badge :type="\App\Enums\TransactionType::from($e->type)" /></td>
                                <td class="text-end text-nowrap @if (\App\Support\Money::isNegative($e->signed)) text-danger @else text-success @endif">{{ \App\Support\Money::format($e->signed, true) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-section>

    @if ($canEdit)
            <x-form.actions class="mt-3">
                <x-button :href="route('workspace.reconciliations.index')" variant="default">Back</x-button>
                <x-button type="submit" variant="default" icon="icon-save">Save progress</x-button>
                <x-button type="submit" name="action" value="complete" icon="icon-check" data-rec-complete>Complete</x-button>
            </x-form.actions>
            <p class="fs-sm text-muted text-end mt-2 mb-0" data-rec-hint>Complete becomes possible when the difference is ₹0.00. It is checked again when you save.</p>
        </form>
    @endif

    @if ($inProgress)
        @can('delete', $r)
            <x-slot:drawers>
                <x-confirm-modal id="delete-rec" title="Delete this reconciliation?" :action="route('workspace.reconciliations.destroy', $r->id)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">Its ticks are released. Your transactions are not changed. You can restore it.</x-confirm-modal>
            </x-slot:drawers>
        @endcan
    @endif
</x-layouts.app>
