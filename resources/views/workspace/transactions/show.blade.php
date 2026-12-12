{{--
    Transaction details (prototype: detail page). "Happened on" is the user-entered occurrence; "Recorded on"
    and "Last changed" are set by the system. They are never substituted for each other.
--}}
@php $t = $transaction; @endphp
<x-layouts.app :title="$t->reference">
    <x-page-header :title="$t->description ?: $t->type->label()" :breadcrumbs="[['label' => 'Transactions', 'href' => route('workspace.transactions.index')], ['label' => $t->reference]]">
        <x-slot:actions>
            @can('transactions.edit')<x-button :href="route('workspace.transactions.edit', $t->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @can('transactions.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-txn">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-section>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <x-txn-type-badge :type="$t->type" />
                    <x-status-badge :status="$t->status" />
                    <span class="ref ms-auto">{{ $t->reference }}</span>
                </div>
                <div class="mb-3"><x-money :amount="(string) $t->amount" :type="$t->type" size="lg" /></div>
                @if ($t->status->value !== 'completed')
                    <x-alert tone="warning">This entry is {{ strtolower($t->status->label()) }}: it does not change any balance or total until it is completed.</x-alert>
                @endif
                <dl class="pmm-meta row mb-0">
                    <dt class="col-sm-4">Happened on</dt><dd class="col-sm-8">{{ \App\View\Display::dateTime($t->occurred_at) }}</dd>
                    @if ($t->type->value === 'transfer')
                        <dt class="col-sm-4">From → to</dt><dd class="col-sm-8"><x-txn.holding :transaction="$t" /></dd>
                    @else
                        <dt class="col-sm-4">{{ $t->type->value === 'income' ? 'Received in' : 'Paid from' }}</dt><dd class="col-sm-8"><x-txn.holding :transaction="$t" /></dd>
                        <dt class="col-sm-4">Category</dt><dd class="col-sm-8">{{ $t->category ? ($t->category->parent ? $t->category->parent->name.' › ' : '').$t->category->name : '—' }}</dd>
                    @endif
                    <dt class="col-sm-4">Payee or payer</dt><dd class="col-sm-8">{{ $t->contact ? $t->contact->name.($t->contact->trashed() ? ' (deleted)' : '') : '—' }}</dd>
                    @if ($t->type->value !== 'transfer')
                        <dt class="col-sm-4">Payment method</dt><dd class="col-sm-8">{{ $t->paymentMethod?->name ?? '—' }}</dd>
                    @endif
                    <dt class="col-sm-4">Notes</dt><dd class="col-sm-8" style="white-space: pre-line">{{ $t->notes ?: '—' }}</dd>
                </dl>
            </x-section>
        </div>
        <div class="col-lg-4">
            <x-section title="Record">
                <dl class="pmm-meta mb-0 fs-sm">
                    <dt>Reference</dt><dd><span class="ref">{{ $t->reference }}</span></dd>
                    <dt>Recorded on</dt><dd>{{ \App\View\Display::dateTime($t->created_at) }}</dd>
                    <dt>Last changed</dt><dd>{{ \App\View\Display::dateTime($t->updated_at) }}</dd>
                </dl>
                <p class="fs-sm text-muted mt-3 mb-0">Correction history, duplicate warnings and attachments arrive in later phases.</p>
            </x-section>
        </div>
    </div>

    @can('transactions.delete')
        <x-slot:drawers>
            <x-confirm-modal id="delete-txn" :title="'Delete '.$t->reference.'?'" :action="route('workspace.transactions.destroy', $t->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">It stops counting in balances and totals. You can restore it from the Recycle Bin view of Transactions.</x-confirm-modal>
        </x-slot:drawers>
    @endcan
</x-layouts.app>
