{{--
    Data table container (server-rendered). Slots: toolbar (search and filters, use <x-table.toolbar>),
    bulk (bulk-action buttons, shown while rows are selected), head (header cells: <th> or <x-table.sort>),
    default slot (body rows), footer (<x-table.pagination>), emptyState (an <x-state>, shown instead of the table when :empty).
    :selectable adds the select-all checkbox; rows then start with <x-table.row-select>. Below 576px rows stack
    as cards (cells need data-label). Selection is client-side only; every bulk action is re-checked on the
    server.
--}}
@props(['label', 'selectable' => false, 'empty' => false, 'stack' => true, 'compact' => false, 'title' => null])
<section {{ $attributes->class('pmm-card') }} aria-label="{{ $label }}" data-table>
    @if ($title || isset($actions))
        <div class="pmm-card-header">
            <div class="min-w-0">@if ($title)<h2 class="pmm-card-title">{{ $title }}</h2>@endif</div>
            @isset($actions)<div class="d-flex gap-2">{{ $actions }}</div>@endisset
        </div>
    @endif
    {{ $toolbar ?? '' }}
    @if ($selectable && isset($bulk))
        <div class="pmm-bulkbar" data-bulkbar role="region" aria-label="Bulk actions">
            <span><strong data-selcount>0</strong> selected</span>
            {{ $bulk }}
            <button type="button" class="btn btn-sm btn-plain ms-auto" data-clear-selection>Clear selection</button>
        </div>
    @endif
    <div class="pmm-table-wrap">
        @if ($empty)
            {{ $emptyState ?? '' }}
        @else
            <table @class(['pmm-table', 'pmm-table-stack' => $stack, 'compact' => $compact])>
                <caption class="visually-hidden">{{ $label }}</caption>
                <thead>
                    <tr>
                        @if ($selectable)
                            <th class="col-check" scope="col"><input class="form-check-input" type="checkbox" data-select-all aria-label="Select all on this page"></th>
                        @endif
                        {{ $head }}
                    </tr>
                </thead>
                <tbody>{{ $slot }}</tbody>
            </table>
        @endif
    </div>
    @isset($footer)
        <div class="pmm-table-footer">{{ $footer }}</div>
    @endisset
</section>
