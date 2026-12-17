{{-- One transaction row (list pages and the recent lists of accounts and cards). --}}
@php $t = $transaction; $trashed = $t->trashed(); @endphp
<tr>
    <td data-label="Date" class="text-nowrap">{{ \App\View\Display::dateTime($t->occurred_at) }}</td>
    <td data-label="Description">
        @if ($trashed)
            <span class="pmm-cell-title">{{ $t->description ?: $t->type->label() }}</span>
        @else
            <a class="pmm-cell-title" href="{{ route('workspace.transactions.show', $t->reference) }}">{{ $t->description ?: $t->type->label() }}</a>
        @endif
        <div class="pmm-cell-sub"><span class="ref">{{ $t->reference }}</span>@if ($t->contact) · {{ $t->contact->name }}@if ($t->contact->trashed()) (deleted)@endif @endif</div>
        {{-- On an account's or card's own page the place column is hidden; a transfer still shows both sides here. --}}
        @if (($hideHolding ?? false) && $t->type->value === 'transfer')<div class="pmm-cell-sub"><x-txn.holding :transaction="$t" /></div>@endif
    </td>
    <td data-label="Category">
        @if ($t->is_split)
            <span class="pmm-split-chip"><i class="icon-split" aria-hidden="true"></i> Split</span>
            <div class="pmm-cell-sub">{{ $t->splits->map(fn ($s) => $s->category?->name)->filter()->unique()->join(', ') }}</div>
        @elseif ($t->category)
            {{ $t->category->parent ? $t->category->parent->name.' › ' : '' }}{{ $t->category->name }}
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    @unless ($hideHolding ?? false)
        <td data-label="Account or card"><x-txn.holding :transaction="$t" /></td>
    @endunless
    <td data-label="Type"><x-txn-type-badge :type="$t->type" /></td>
    <td data-label="Status"><x-status-badge :status="$t->status" /></td>
    <td data-label="Amount" class="text-end text-nowrap"><x-money :amount="(string) $t->amount" :type="$t->type" /></td>
    @if ($showBalance ?? false)
        <td data-label="Balance after" class="text-end text-nowrap">@if ($balanceAfter !== null)<x-money :amount="$balanceAfter" />@endif</td>
    @endif
    @if ($actions ?? true)
        <td class="col-actions">
            @if ($trashed)
                @include('workspace._bin-actions', ['module' => 'transactions', 'key' => $t->reference, 'name' => $t->reference,
                    'restore' => route('workspace.transactions.restore', $t->reference), 'force' => route('workspace.transactions.force-delete', $t->reference)])
            @else
                <x-dropdown-actions :label="'Actions for '.$t->reference">
                    <x-dropdown-item :href="route('workspace.transactions.show', $t->reference)" icon="icon-eye">View</x-dropdown-item>
                    @can('transactions.edit')<x-dropdown-item :href="route('workspace.transactions.edit', $t->reference)" icon="icon-pencil">Edit</x-dropdown-item>@endcan
                    @can('transactions.delete')
                        <x-dropdown-item divider />
                        <x-dropdown-item :modal="'delete-'.$t->reference" icon="icon-trash-2" danger>Delete</x-dropdown-item>
                    @endcan
                </x-dropdown-actions>
                @can('transactions.delete')
                    @push('modals')
                        <x-confirm-modal :id="'delete-'.$t->reference" :title="'Delete '.$t->reference.'?'" :action="route('workspace.transactions.destroy', $t->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">It stops counting in balances and totals. You can restore it.</x-confirm-modal>
                    @endpush
                @endcan
            @endif
        </td>
    @endif
</tr>
