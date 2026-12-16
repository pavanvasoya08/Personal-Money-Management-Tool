{{--
    Global search (Phase 15, MRD Part 26): the signed-in user's own records in modules they may view, plus the
    Help guides they may read. Deleted records (Recycle Bin) are not searched.
--}}
<x-layouts.app title="Search">
    <x-page-header title="Search" subtitle="Your own records only — transactions, accounts, cards, plans, notes, documents and more, plus Help guides." />

    <x-section>
        <form method="GET" action="{{ route('workspace.search') }}" role="search" class="d-flex gap-2 flex-wrap">
            <label class="visually-hidden" for="pmm-search-page">Search my records</label>
            <input id="pmm-search-page" type="search" name="q" value="{{ $term }}" maxlength="100" class="form-control" style="max-width:32rem"
                   placeholder="A reference like TXN-000012, a name, a description…" autofocus>
            <x-button type="submit" icon="icon-search">Search</x-button>
        </form>
        <p class="text-muted small mb-0 mt-2">Type at least 2 characters. A full reference (for example TXN-000012) finds that one record.</p>
    </x-section>

    @if (mb_strlen($term) >= 2)
        @if ($results === [])
            <x-state kind="no-results" title="Nothing found">No records of yours match “{{ $term }}”. Records in the Recycle Bin are not searched.</x-state>
        @else
            <div class="row g-3 mt-1">
                @foreach ($results as $key => $group)
                    <div class="col-12 col-lg-6">
                        <x-section :title="$group['label']" :subtitle="$group['count'].' '.($group['count'] === 1 ? 'match' : 'matches')">
                            <ul class="list-unstyled mb-0">
                                @foreach ($group['items'] as $item)
                                    <li class="py-1 d-flex justify-content-between gap-2">
                                        <a href="{{ $item['url'] }}" class="text-truncate">{{ $item['title'] }}</a>
                                        @if ($item['reference'])<span class="text-muted small font-monospace">{{ $item['reference'] }}</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                            @if ($group['count'] > count($group['items']) && $group['more'])
                                <a href="{{ $group['more'] }}" class="small d-inline-block mt-2">See all {{ $group['count'] }} in {{ $group['label'] }}</a>
                            @endif
                        </x-section>
                    </div>
                @endforeach
            </div>
        @endif
    @endif
</x-layouts.app>
