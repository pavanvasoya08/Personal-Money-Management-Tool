{{--
    Data table container (server-rendered). Slots: tabs (a view switch shown above the toolbar), toolbar (search and filters, use <x-table.toolbar>),
    bulk (bulk-action buttons, shown while rows are selected), head (header cells: <th> or <x-table.sort>),
    default slot (body rows), footer (<x-table.pagination>), emptyState (an <x-state>, shown instead of the table when :empty).
    :selectable adds the select-all checkbox; rows then start with <x-table.row-select>. Below 576px rows stack
    as cards (cells need data-label). Selection is client-side only; every bulk action is re-checked on the
    server.
--}}
@props(['label', 'selectable' => false, 'empty' => false, 'stack' => true, 'compact' => false, 'title' => null, 'subtitle' => null, 'page' => false, 'tabsInline' => false])
{{-- :tabs-inline="true" puts the tabs slot on the same row as the search and filters. --}}
{{-- :page="true" makes the title the page heading (h1) inside the card, as on the reference list screens. --}}
<section {{ $attributes->class(['pmm-card', 'pmm-list-card' => $page]) }} aria-label="{{ $label }}" data-table>
    @if ($title || isset($actions))
        <div class="pmm-card-header">
            <div class="min-w-0">
                @if ($title)
                    @if ($page)<h1 class="pmm-list-title">{{ $title }}</h1>@else<h2 class="pmm-card-title">{{ $title }}</h2>@endif
                @endif
                @if ($subtitle)<p class="pmm-card-subtitle mb-0">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)<div class="d-flex gap-2 flex-wrap">{{ $actions }}</div>@endisset
        </div>
    @endif
    @isset($tabs)
        {{-- A view switch (for example All / Recycle Bin) at the top of the card, above the search and filters. --}}
        <div @class(['pmm-table-top', 'pmm-table-top-inline' => $tabsInline])>
            <div class="pmm-table-tabs">{{ $tabs }}</div>
            {{ $toolbar ?? '' }}
        </div>
    @else
        {{ $toolbar ?? '' }}
    @endisset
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
