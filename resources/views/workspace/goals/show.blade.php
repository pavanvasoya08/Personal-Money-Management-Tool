{{--
    Goal details: progress, what is needed each month until the target date, a form to add money or take money
    out (optionally recording the transfer to or from the linked account), and every entry.
--}}
@php
    $g = $goal;
    $f = $figures;
    $canEdit = auth()->user()->can('update', $g);
@endphp
<x-layouts.app :title="$g->name">
    <x-page-header :title="$g->name" :breadcrumbs="[['label' => 'Financial goals', 'href' => route('workspace.goals.index')], ['label' => $g->reference]]"
        :subtitle="($g->target_date ? 'Target date '.\App\View\Display::calendarDate($g->target_date->format('Y-m-d')) : 'No target date').($g->linkedAccount ? ' · kept in '.$g->linkedAccount->name : '')">
        <x-slot:actions>
            @can('goals.edit')<x-button :href="route('workspace.goals.edit', $g->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @can('goals.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-goal">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($g->status === 'achieved')
        <x-alert tone="success">Target reached — well done. You can keep adding money or take some out.</x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Target" icon="icon-target" tone="primary"><x-money :amount="$f['target']" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Saved" icon="icon-piggy-bank" tone="income"><x-money :amount="$f['saved']" /><x-slot:foot><x-progress :value="$f['bar']" :text="$f['progress'].'%'" label="Share of the target saved" /></x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Still to save" icon="icon-flag" tone="primary"><x-money :amount="$f['remaining']" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Needed each month" icon="icon-calendar" tone="warning">
                @if ($f['per_month'])<x-money :amount="$f['per_month']" />@else<span class="text-muted">—</span>@endif
                <x-slot:foot>{{ $f['per_month'] ? 'For '.$f['months_left'].' '.($f['months_left'] === 1 ? 'month' : 'months').' left' : ($g->target_date ? ($f['remaining'] === '0.00' ? 'Nothing more needed' : 'The target date has passed') : 'Set a target date to see this') }}</x-slot:foot>
            </x-stat-card>
        </div>
    </div>

    <div class="row g-3">
        @if ($canEdit)
            <div class="col-lg-5">
                <x-section title="Add or take out money">
                    <form method="POST" action="{{ route('workspace.goals.entries.store', $g->reference) }}" novalidate data-goal-entry>
                        @csrf
                        <div class="mb-3">
                            <x-segmented name="direction" label="Add or take out" :value="old('direction', 'contribution')" :options="\App\Services\Planning\GoalManager::DIRECTIONS" />
                            <x-form.error name="direction" />
                        </div>
                        <div class="row g-3">
                            <x-form.currency name="amount" label="Amount" :required="true" col="col-sm-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" />
                        </div>
                        <x-form.input name="note" label="Note" maxlength="255" placeholder="Optional" />
                        @if ($g->linked_account_id)
                            <x-form.check type="switch" name="move_money" label="Also record the money moving" :checked="(bool) old('move_money')" data-move-money
                                help="Records a transfer between {{ $g->linkedAccount?->name }} and the account you choose." />
                            <div data-move-account>
                                <x-form.select name="account" label="Move it from" :value="old('account')" placeholder="Choose an account">
                                    @foreach ($accounts as $account)
                                        <option value="account:{{ $account->id }}" @selected(old('account') === 'account:'.$account->id)>{{ $account->name }}{{ $account->account_number_last4 ? ' ••'.$account->account_number_last4 : '' }}</option>
                                    @endforeach
                                </x-form.select>
                            </div>
                        @else
                            <p class="fs-sm text-muted">Link an account to this goal (Edit) to record the money moving as a transfer too.</p>
                        @endif
                        <x-button type="submit" icon="icon-check" data-loading-text="Saving…">Save</x-button>
                    </form>
                </x-section>
            </div>
        @endif
        <div class="{{ $canEdit ? 'col-lg-7' : 'col-12' }}">
            <x-section title="Entries">
                @if ($entries->isEmpty())
                    <p class="text-muted mb-0">No money added yet.</p>
                @else
                    <div class="table-responsive">
                        <table class="table pmm-table pmm-table-plain mb-0">
                            <thead><tr><th scope="col">When</th><th scope="col">Entry</th><th scope="col" class="text-end">Amount</th><th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($entries as $entry)
                                    @php $in = $entry->direction === 'contribution'; @endphp
                                    <tr>
                                        <td class="text-nowrap">{{ \App\View\Display::dateTime($entry->occurred_at) }}</td>
                                        <td>
                                            <span class="pmm-cell-title">{{ $in ? 'Added' : 'Taken out' }}</span>
                                            <div class="pmm-cell-sub">
                                                {{ $entry->note ?: '' }}
                                                @if ($entry->transaction_id && isset($transfers[$entry->transaction_id]))
                                                    {{ $entry->note ? '·' : '' }} Transfer <a class="ref" href="{{ route('workspace.transactions.show', $transfers[$entry->transaction_id]) }}">{{ $transfers[$entry->transaction_id] }}</a>
                                                @endif
                                            </div>
                                        </td>
                                        <td @class(['text-end text-nowrap fw-semibold', 'text-income' => $in, 'text-expense' => ! $in])>{{ ($in ? '+' : '−').\App\Support\Money::format((string) $entry->amount) }}</td>
                                        <td class="col-actions">
                                            @if ($canEdit)
                                                <form method="POST" action="{{ route('workspace.goals.entries.destroy', [$g->reference, $entry->id]) }}" class="d-inline">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-plain btn-icon" title="Remove this entry"><i class="icon-trash-2" aria-hidden="true"></i><span class="visually-hidden">Remove this entry</span></button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-section>
            @if ($g->notes)
                <x-section title="Notes" class="mt-3"><div style="white-space: pre-line">{{ $g->notes }}</div></x-section>
            @endif
        </div>
    </div>

    @can('goals.delete')
        <x-slot:drawers>
            <x-confirm-modal id="delete-goal" :title="'Delete '.$g->name.'?'" :action="route('workspace.goals.destroy', $g->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">Its entries go with it. Transfers already recorded stay in Transactions. You can restore it.</x-confirm-modal>
        </x-slot:drawers>
    @endcan
    @include('workspace._related', ['type' => 'goal', 'record' => $goal])
</x-layouts.app>
