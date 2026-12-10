{{--
    Pagination footer for a LengthAwarePaginator: record count, page links (with gaps for long ranges) and the
    page-size selector.
--}}
@props(['paginator', 'sizes' => [10, 25, 50, 100], 'param' => 'per_page'])
@php
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $pages = collect(range(1, max(1, $last)))->filter(fn ($p) => $p === 1 || $p === $last || abs($p - $current) <= 1)->values();
@endphp
<span>
    @if ($paginator->total() > 0)
        Showing <strong>{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> of <strong>{{ $paginator->total() }}</strong> records
    @else
        No records
    @endif
</span>
<div class="d-flex align-items-center gap-2 flex-wrap">
    @if ($last > 1)
        <nav aria-label="Pagination">
            <ul class="pagination">
                <li @class(['page-item', 'disabled' => $paginator->onFirstPage()])>
                    <a class="page-link" href="{{ $paginator->previousPageUrl() ?? '#' }}" aria-label="Previous page" @if ($paginator->onFirstPage()) aria-disabled="true" tabindex="-1" @endif><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
                </li>
                @foreach ($pages as $i => $page)
                    @if ($i > 0 && $page - $pages[$i - 1] > 1)
                        <li class="page-item disabled"><span class="page-link">…</span></li>
                    @endif
                    <li @class(['page-item', 'active' => $page === $current])>
                        <a class="page-link" href="{{ $paginator->url($page) }}" @if ($page === $current) aria-current="page" @endif>{{ $page }}</a>
                    </li>
                @endforeach
                <li @class(['page-item', 'disabled' => ! $paginator->hasMorePages()])>
                    <a class="page-link" href="{{ $paginator->nextPageUrl() ?? '#' }}" aria-label="Next page" @if (! $paginator->hasMorePages()) aria-disabled="true" tabindex="-1" @endif><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                </li>
            </ul>
        </nav>
    @endif
    <x-table.page-size :sizes="$sizes" :param="$param" :current="$paginator->perPage()" />
</div>
