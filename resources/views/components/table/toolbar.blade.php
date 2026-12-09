{{--
    Search and filter toolbar: a GET form, so search and filters work without JavaScript and the page URL can
    be bookmarked. Other query parameters (sort, page size) are kept; the page resets to 1. Put filter
    selects in the slot (add data-auto-submit to submit on change).
--}}
@props(['action' => null, 'search' => true, 'placeholder' => 'Search…', 'param' => 'q', 'keep' => ['sort', 'dir', 'per_page']])
<form method="GET" action="{{ $action ?? url()->current() }}" {{ $attributes->class('pmm-table-toolbar') }} role="search">
    @foreach ($keep as $key)
        @if (request()->filled($key))
            <input type="hidden" name="{{ $key }}" value="{{ request($key) }}">
        @endif
    @endforeach
    @if ($search)
        <div class="pmm-search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input type="search" name="{{ $param }}" value="{{ request($param) }}" class="form-control" placeholder="{{ $placeholder }}" aria-label="{{ $placeholder }}">
        </div>
    @endif
    {{ $slot }}
    <button type="submit" class="btn btn-default"><i class="bi bi-funnel" aria-hidden="true"></i><span>Apply</span></button>
    @if (collect(request()->except([...$keep, 'page']))->filter(fn ($value) => filled($value))->isNotEmpty())
        <a href="{{ url()->current() }}" class="btn btn-plain">Reset</a>
    @endif
</form>
