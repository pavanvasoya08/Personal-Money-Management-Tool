{{-- One guide: cleaned article HTML (Help images served by help.media), last-updated date and related guides the reader may read. --}}
<x-layouts.app :title="$article->title">
    <x-page-header :title="$article->title" :breadcrumbs="[['label' => 'Help & Guides', 'href' => route('help.index')], ['label' => $article->helpCategory->name, 'href' => route('help.index', ['category' => $article->helpCategory->slug])]]"
        :subtitle="'Last updated '.\App\View\Display::date($article->content_updated_at)" />
    <div class="row g-3">
        <div class="col-lg-8">
            <x-section>
                @if ($article->summary)<p class="lead fs-6 text-muted">{{ $article->summary }}</p>@endif
                <div class="pmm-rich-text">{!! $article->body_html !!}</div>
            </x-section>
        </div>
        <div class="col-lg-4">
            <x-section title="Related guides">
                @if ($related->isEmpty())
                    <p class="text-muted mb-0">No related guides.</p>
                @else
                    <ul class="list-unstyled mb-0">
                        @foreach ($related as $r)
                            <li class="py-1"><a href="{{ route('help.show', $r->slug) }}">{{ $r->title }}</a>@if ($r->summary)<div class="fs-sm text-muted">{{ $r->summary }}</div>@endif</li>
                        @endforeach
                    </ul>
                @endif
            </x-section>
            <x-button :href="route('help.index')" variant="default" icon="icon-arrow-left" class="mt-3">All guides</x-button>
        </div>
    </div>
</x-layouts.app>
