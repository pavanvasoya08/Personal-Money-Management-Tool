{{-- Help & Guides Center: categories, search, guides. Only guides the reader may read are listed (HelpLibrary). --}}
<x-layouts.app title="Help & Guides">
    <x-page-header title="Help & Guides" subtitle="Step-by-step guides, tips and answers for the parts of the app you use." />
    <form method="GET" action="{{ route('help.index') }}" class="pmm-help-search mb-3" role="search">
        <label class="visually-hidden" for="help-q">Search the guides</label>
        <div class="input-group">
            <span class="input-group-text"><i class="icon-search" aria-hidden="true"></i></span>
            <input type="search" id="help-q" name="q" value="{{ $q }}" class="form-control" placeholder="Search the guides, for example refund or EMI" maxlength="100">
            @if ($category)<input type="hidden" name="category" value="{{ $category->slug }}">@endif
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>

    @if ($categories->isNotEmpty())
        <ul class="nav nav-pills pmm-bin-switch mb-3" aria-label="Categories">
            <li class="nav-item"><a @class(['nav-link', 'active' => ! $category]) href="{{ route('help.index', $q !== '' ? ['q' => $q] : []) }}">All</a></li>
            @foreach ($categories as $c)
                <li class="nav-item"><a @class(['nav-link', 'active' => $category?->id === $c->id]) href="{{ route('help.index', array_filter(['category' => $c->slug, 'q' => $q])) }}">{{ $c->name }}</a></li>
            @endforeach
        </ul>
    @endif

    @if ($articles->isEmpty())
        @if ($searching)
            <x-state kind="no-results">No guides match your search. Try a shorter word.</x-state>
        @else
            <x-state kind="empty" icon="icon-book-open" title="No guides yet">Guides appear here once they are published.</x-state>
        @endif
    @else
        @php $byCategory = $articles->groupBy('help_category_id'); @endphp
        @foreach ($categories as $c)
            @continue(! $byCategory->has($c->id))
            <x-section :title="$c->name" class="mb-3">
                <div class="row g-3">
                    @foreach ($byCategory[$c->id] as $a)
                        <div class="col-md-6 col-xl-4">
                            <a class="pmm-help-card" href="{{ route('help.show', $a->slug) }}">
                                <span class="pmm-cell-title">{{ $a->title }}</span>
                                @if ($a->summary)<span class="fs-sm text-muted d-block">{{ $a->summary }}</span>@endif
                            </a>
                        </div>
                    @endforeach
                </div>
            </x-section>
        @endforeach
    @endif
</x-layouts.app>
