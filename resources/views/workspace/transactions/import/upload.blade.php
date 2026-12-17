{{-- NEW-002 step 1: choose the account or card and the statement CSV. The file is read once and never stored. --}}
<x-layouts.app title="Import transactions">
    <x-page-header title="Import from a statement (CSV)" :breadcrumbs="[['label' => 'Transactions', 'href' => route('workspace.transactions.index')], ['label' => 'Import']]"
        subtitle="Download a CSV statement from your bank or card website, then check each row before it is saved. Nothing is recorded until you tick it." />
    @include('workspace.transactions.import._steps', ['step' => 1])
    @if ($holdings === [])
        <x-alert tone="warning">You have no active account or card yet. <a href="{{ route('workspace.accounts.create') }}">Add an account</a> first.</x-alert>
    @else
        <form method="POST" action="{{ route('workspace.transactions.import.upload') }}" enctype="multipart/form-data" novalidate>
            @csrf
            <x-section>
                <div class="row">
                    <x-form.select name="holding" label="Statement of" :options="$holdings" :required="true" placeholder="Choose an account or card" col="col-md-6 mb-3" data-searchable />
                    <div class="col-md-6 mb-3">
                        <label class="form-label" for="import-file">CSV file <span class="text-danger" aria-hidden="true">*</span></label>
                        <input type="file" id="import-file" name="file" accept=".csv,text/csv" @class(['form-control', 'is-invalid' => $errors->has('file')]) required aria-describedby="import-file-help">
                        <div class="form-text" id="import-file-help">Up to 1 MB and {{ number_format(\App\Services\Import\StatementCsv::MAX_ROWS) }} rows. The first row must name the columns.</div>
                        <x-form.error name="file" />
                    </div>
                </div>
                <p class="fs-sm text-muted mb-0">Debit card spends: choose the bank account. Card bill payments and refunds are not imported; record them as a transfer or from the original expense.</p>
            </x-section>
            <x-form.actions>
                <x-button :href="route('workspace.transactions.index')" variant="default">Cancel</x-button>
                <x-button type="submit" icon="icon-arrow-right">Continue</x-button>
            </x-form.actions>
        </form>
    @endif
</x-layouts.app>
