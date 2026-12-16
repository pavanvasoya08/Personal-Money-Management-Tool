{{--
    NEW-002 step 3: every row starts unticked; the user ticks the rows to record. A row that looks like an entry
    already recorded needs a second tick. Rows that cannot be imported say why. Saving uses the normal rules.
--}}
@php
    $c = $import['candidates'];
    $ok = collect($c)->whereNull('problem');
    $kinds = ['expense' => $categories['expense'], 'income' => $categories['income']];
@endphp
<x-layouts.app title="Import transactions">
    <x-page-header title="Review and tick rows" :breadcrumbs="[['label' => 'Transactions', 'href' => route('workspace.transactions.index')], ['label' => 'Import']]"
        :subtitle="'Statement of '.$import['label'].' · '.$ok->count().' of '.count($c).' rows can be imported'" />
    @include('workspace.transactions.import._steps', ['step' => 3])
    <form method="POST" action="{{ route('workspace.transactions.import.store') }}" novalidate>
        @csrf
        <x-section title="Categories" subtitle="Used for each ticked row whose own category you leave empty.">
            <div class="row">
                <x-form.select name="default_expense" label="Category for expenses" :options="$kinds['expense']" placeholder="Choose per row" col="col-md-6 mb-0" data-searchable />
                <x-form.select name="default_income" label="Category for income" :options="$kinds['income']" placeholder="Choose per row" col="col-md-6 mb-0" data-searchable />
            </div>
        </x-section>
        <x-table label="Rows to import" class="mt-3" :empty="count($c) === 0">
            <x-slot:actions>
                <button type="button" class="btn btn-default btn-sm" data-check-group="import" data-checked="1">Tick all rows that can be saved</button>
                <button type="button" class="btn btn-plain btn-sm" data-check-group="import" data-checked="0">Clear</button>
            </x-slot:actions>
            <x-slot:head>
                <th scope="col"><span class="visually-hidden">Import</span></th><th scope="col">Line</th><th scope="col">Date</th><th scope="col">Description</th>
                <th scope="col">Type</th><th scope="col" class="text-end">Amount</th><th scope="col">Category</th><th scope="col">Note</th>
            </x-slot:head>
            @foreach ($c as $i => $row)
                <tr @class(['text-muted' => $row['problem'] !== null])>
                    <td data-label="Import">
                        @if ($row['problem'] === null)
                            <input type="checkbox" class="form-check-input" name="rows[{{ $i }}][import]" value="1" data-group="import" aria-label="Import line {{ $row['line'] }}">
                        @endif
                    </td>
                    <td data-label="Line">{{ $row['line'] }}</td>
                    <td data-label="Date" class="text-nowrap">{{ $row['date'] ? \App\View\Display::calendarDate($row['date']) : '—' }}</td>
                    <td data-label="Description">{{ $row['description'] !== '' ? $row['description'] : '—' }}</td>
                    <td data-label="Type">{{ $row['problem'] === null ? ucfirst($row['type']) : '—' }}</td>
                    <td data-label="Amount" class="text-end text-nowrap">{{ $row['amount'] !== null ? \App\Support\Money::format($row['amount']) : '—' }}</td>
                    <td data-label="Category">
                        @if ($row['problem'] === null)
                            <select name="rows[{{ $i }}][category_id]" class="form-select form-select-sm" aria-label="Category for line {{ $row['line'] }}" data-searchable>
                                <option value="">Use the category above</option>
                                @foreach ($kinds[$row['type']] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                            </select>
                        @endif
                    </td>
                    <td data-label="Note">
                        @if ($row['problem'] !== null)
                            {{ $row['problem'] }}
                        @elseif ($row['duplicate'])
                            <span class="text-warning-emphasis"><i class="icon-copy" aria-hidden="true"></i> Looks like an entry you already have.</span>
                            <div class="form-check mt-1">
                                <input type="checkbox" class="form-check-input" id="dup-{{ $i }}" name="rows[{{ $i }}][duplicate_ok]" value="1">
                                <label class="form-check-label fs-sm" for="dup-{{ $i }}">Save it anyway</label>
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
            <x-slot:emptyState><x-state kind="empty" title="No rows">The file has no rows to import.</x-state></x-slot:emptyState>
        </x-table>
        <x-form.actions>
            <x-slot:start>
                <a class="btn btn-plain" href="{{ route('workspace.transactions.import.map') }}">Back to columns</a>
                <button type="submit" form="import-cancel" class="btn btn-plain">Cancel import</button>
            </x-slot:start>
            <x-button type="submit" icon="icon-check">Save ticked rows</x-button>
        </x-form.actions>
    </form>
    <form id="import-cancel" method="POST" action="{{ route('workspace.transactions.import.cancel') }}">@csrf</form>
</x-layouts.app>
