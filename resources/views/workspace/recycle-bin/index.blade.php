{{--
    The central Recycle Bin: the user's own deleted records from every module they may view, with the date each
    one is deleted permanently by the system (60 days). Restore or delete one, the selected ones, all matching
    the filters, or Empty Recycle Bin. Permanent deletion of several records needs the typed word DELETE.
--}}
@php
    $canRestore = auth()->user()->can('recycle_bin.restore');
    $canDelete = auth()->user()->can('recycle_bin.perm_delete');
    $filters = request()->only(['type', 'q', 'from', 'to']);
@endphp
<x-layouts.app title="Recycle Bin">
    <x-page-header title="Recycle Bin" subtitle="Deleted records stay here for 60 days and no longer count anywhere. After that they are deleted permanently by themselves.">
        @if ($canDelete && $total > 0)
            <x-slot:actions><x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#bin-empty">Empty Recycle Bin</x-button></x-slot:actions>
        @endif
    </x-page-header>

    @if (session('binFailures'))
        <x-alert tone="warning" class="mb-3">
            <strong>{{ count(session('binFailures')) }} {{ count(session('binFailures')) === 1 ? 'record was' : 'records were' }} not changed:</strong>
            <ul class="mb-0 mt-1">@foreach (session('binFailures') as [$what, $why])<li><span class="ref">{{ $what }}</span> — {{ $why }}</li>@endforeach</ul>
        </x-alert>
    @endif
    <x-form.error name="confirmation" />

    <x-table label="Recycle Bin" :selectable="$canRestore || $canDelete" :empty="$rows->isEmpty()" data-bin-table>
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search name or reference…" :keep="['per_page', 'sort']">
                <select name="type" class="form-select w-auto" aria-label="Module" data-auto-submit>
                    <option value="">Module: All</option>
                    @foreach ($types as $value => $label)<option value="{{ $value }}" @selected(request('type') === $value)>{{ $label }}</option>@endforeach
                </select>
                <label class="visually-hidden" for="bin-from">Deleted from</label>
                <input type="date" id="bin-from" name="from" value="{{ request('from') }}" class="form-control w-auto" title="Deleted from">
                <label class="visually-hidden" for="bin-to">Deleted to</label>
                <input type="date" id="bin-to" name="to" value="{{ request('to') }}" class="form-control w-auto" title="Deleted to">
                <select name="sort" class="form-select w-auto" aria-label="Sort" data-auto-submit>
                    @foreach (\App\Http\Controllers\Workspace\RecycleBinController::SORTS as $value => $label)<option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>@endforeach
                </select>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:bulk>
            @if ($rows->total() > $rows->count())
                <button type="button" class="btn btn-sm btn-plain" data-bin-select-matching data-total="{{ $total }}">Select all {{ $total }} records</button>
            @endif
            @if ($canRestore)<x-button size="sm" variant="default" icon="icon-rotate-ccw" data-bs-toggle="modal" data-bs-target="#bin-bulk-restore">Restore</x-button>@endif
            @if ($canDelete)<x-button size="sm" variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#bin-bulk-delete">Delete permanently</x-button>@endif
        </x-slot:bulk>
        <x-slot:head>
            <th scope="col">Record</th><th scope="col">Module</th><th scope="col">Deleted</th><th scope="col">Deleted permanently on</th>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($rows as $row)
            @php
                $key = $row->type.':'.$row->id;
                $expires = \App\Services\Records\RecycleBin::expiresAt($row->deleted_at);
                $expiresLocal = \App\Support\UserTime::toLocal($expires->format('Y-m-d H:i:s'), $timezone)->format('Y-m-d');
                $left = max(0, \App\Services\Obligations\Clock::daysBetween($today, $expiresLocal));
            @endphp
            <tr>
                @if ($canRestore || $canDelete)<x-table.row-select :value="$key" name="keys[]" :label="$row->name" />@endif
                <td data-label="Record"><span class="pmm-cell-title">{{ $row->name ?: \App\Services\Records\RecycleBin::TYPES[$row->type][1] }}</span>@if ($row->reference)<div class="pmm-cell-sub ref">{{ $row->reference }}</div>@endif</td>
                <td data-label="Module">{{ \App\Services\Records\RecycleBin::TYPES[$row->type][1] }}</td>
                <td data-label="Deleted" class="text-nowrap">{{ \App\View\Display::dateTime($row->deleted_at) }}</td>
                <td data-label="Deleted permanently on" class="text-nowrap">
                    {{ \App\View\Display::calendarDate($expiresLocal) }}
                    <div @class(['fs-sm', 'text-danger' => $left <= 7, 'text-muted' => $left > 7])>{{ $left === 0 ? 'Today' : ($left === 1 ? 'In 1 day' : 'In '.$left.' days') }}</div>
                </td>
                <td class="col-actions">
                    <x-dropdown-actions :label="'Actions for '.($row->name ?: $row->reference)">
                        @if ($canRestore)<x-dropdown-item :action="route('workspace.recycle-bin.restore', $filters + ['keys' => [$key]])" icon="icon-rotate-ccw">Restore</x-dropdown-item>@endif
                        @if ($canDelete)
                            <x-dropdown-item divider />
                            <x-dropdown-item :modal="'bin-delete-'.$row->id" icon="icon-trash-2" danger>Delete permanently</x-dropdown-item>
                        @endif
                    </x-dropdown-actions>
                    @if ($canDelete)
                        @push('modals')
                            <x-confirm-modal :id="'bin-delete-'.$row->id" :title="'Delete '.($row->name ?: $row->reference).' permanently?'" :action="route('workspace.recycle-bin.delete', $filters + ['keys' => [$key]])" tone="danger" confirm-label="Delete permanently">This cannot be undone. Its reference is never used again.</x-confirm-modal>
                        @endpush
                    @endif
                </td>
            </tr>
        @endforeach
        <x-slot:emptyState>
            @if (request()->hasAny(['q', 'type', 'from', 'to']))
                <x-state kind="no-results">Nothing in the Recycle Bin matches.</x-state>
            @else
                <x-state kind="empty" icon="icon-trash-2" title="The Recycle Bin is empty">Records you delete stay here for 60 days, so you can bring them back.</x-state>
            @endif
        </x-slot:emptyState>
        <x-slot:footer><x-table.pagination :paginator="$rows" /></x-slot:footer>
    </x-table>

    @push('modals')
        @if ($canRestore)
            <x-confirm-modal id="bin-bulk-restore" title="Restore the selected records?" :action="route('workspace.recycle-bin.restore', $filters)" confirm-label="Restore" icon="icon-rotate-ccw">
                Records come back with their entries. A record that needs something still in the Recycle Bin is left here and listed.
            </x-confirm-modal>
        @endif
        @if ($canDelete)
            <x-confirm-modal id="bin-bulk-delete" title="Delete the selected records permanently?" :action="route('workspace.recycle-bin.delete', $filters)" tone="danger" phrase="DELETE" confirm-label="Delete permanently">
                This cannot be undone. Files attached to them are removed too.
            </x-confirm-modal>
            <x-confirm-modal id="bin-empty" :title="'Empty the Recycle Bin ('.$total.' '.($total === 1 ? 'record' : 'records').')?'" :action="route('workspace.recycle-bin.empty')" tone="danger" phrase="DELETE" confirm-label="Empty Recycle Bin">
                Every record in your Recycle Bin is deleted permanently, including those of other pages. This cannot be undone.
            </x-confirm-modal>
        @endif
    @endpush
</x-layouts.app>
