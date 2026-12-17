{{-- NEW-002 step 2: which column holds the date, description and amount; the first rows are shown to help. --}}
@php
    $cols = collect($import['header'])->mapWithKeys(fn ($name, $i) => [$i => ($name !== '' ? $name : 'Column '.($i + 1))])->all();
    $splitGuess = $guess['amount'] === null && $guess['debit'] !== null && $guess['credit'] !== null;
@endphp
<x-layouts.app title="Import transactions">
    <x-page-header title="Choose the columns" :breadcrumbs="[['label' => 'Transactions', 'href' => route('workspace.transactions.index')], ['label' => 'Import']]"
        :subtitle="'Statement of '.$import['label'].' · '.count($import['rows']).' rows'" />
    @include('workspace.transactions.import._steps', ['step' => 2])
    <form method="POST" action="{{ route('workspace.transactions.import.review') }}" novalidate>
        @csrf
        <x-section title="Columns">
            <div class="row">
                <x-form.select name="date_col" label="Date" :options="$cols" :value="$guess['date']" :required="true" col="col-md-4 mb-3" />
                <x-form.select name="date_format" label="Date format" :options="\App\Services\Import\StatementCsv::DATE_FORMATS" value="d/m/Y" :required="true" col="col-md-4 mb-3" />
                <x-form.select name="description_col" label="Description" :options="$cols" :value="$guess['description']" placeholder="None" col="col-md-4 mb-3" />
            </div>
            <x-segmented name="amount_mode" label="Amounts are in" :value="$splitGuess ? 'split' : 'signed'" :options="['signed' => 'One amount column', 'split' => 'Separate debit and credit columns']" />
            <div class="row mt-3">
                <x-form.select name="amount_col" label="Amount" :options="$cols" :value="$guess['amount']" placeholder="Choose" col="col-md-4 mb-3" />
                <x-form.select name="out_sign" label="Money out is shown as" :options="['negative' => 'A negative amount (−450.00) or Dr', 'positive' => 'A positive amount (450.00)']" value="negative" col="col-md-4 mb-3" />
                <x-form.select name="debit_col" label="Debit (money out)" :options="$cols" :value="$guess['debit']" placeholder="Choose" col="col-md-2 mb-3" />
                <x-form.select name="credit_col" label="Credit (money in)" :options="$cols" :value="$guess['credit']" placeholder="Choose" col="col-md-2 mb-3" />
            </div>
            <p class="fs-sm text-muted mb-0">With one amount column, fill in Amount and “Money out is shown as”. With separate columns, fill in Debit and Credit.</p>
        </x-section>
        <x-section title="First rows of your file" class="mt-3">
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead><tr>@foreach ($cols as $name)<th scope="col">{{ $name }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach (array_slice($import['rows'], 0, 5) as $row)
                            <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-section>
        <x-form.actions>
            <x-slot:start>
                <button type="submit" form="import-cancel" class="btn btn-plain">Cancel import</button>
            </x-slot:start>
            <x-button type="submit" icon="icon-arrow-right">Review rows</x-button>
        </x-form.actions>
    </form>
    <form id="import-cancel" method="POST" action="{{ route('workspace.transactions.import.cancel') }}">@csrf</form>
</x-layouts.app>
