{{-- Write or edit a Help article (Super Admin). The body is cleaned on the server; screenshots are uploaded to Help media. --}}
@php
    $editing = $article !== null;
    $title = $editing ? 'Edit article' : 'New article';
    $selected = collect(old('related', $related))->map(fn ($id) => (string) $id)->all();
@endphp
<x-layouts.app :title="$title" workspace="admin">
    <x-page-header :title="$title" :breadcrumbs="[['label' => 'Help articles', 'href' => route('admin.help.index')], ['label' => $editing ? $article->title : 'New']]"
        :subtitle="$editing ? (\App\Services\Help\HelpEditor::STATUSES[$article->status].' · last updated '.\App\View\Display::date($article->content_updated_at)) : 'Saved as a draft. Readers see it only after you publish it.'">
        @if ($editing)
            <x-slot:actions>
                @if ($article->status === 'published')
                    <x-button :href="route('help.show', $article->slug)" variant="default" icon="icon-eye">View</x-button>
                    @can('admin.help.unpublish')<form method="POST" action="{{ route('admin.help.unpublish', $article->id) }}">@csrf<x-button type="submit" variant="default" icon="icon-eye-off">Unpublish</x-button></form>@endcan
                @else
                    @can('admin.help.publish')<form method="POST" action="{{ route('admin.help.publish', $article->id) }}">@csrf<x-button type="submit" icon="icon-send">Publish</x-button></form>@endcan
                @endif
            </x-slot:actions>
        @endif
    </x-page-header>
    @if ($categories === [])
        <x-alert tone="warning">Add a category first, then write the article.</x-alert>
    @endif
    <form method="POST" action="{{ $editing ? route('admin.help.update', $article->id) : route('admin.help.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Article">
                    <x-form.input name="title" label="Title" :value="$article?->title" :required="true" maxlength="200" />
                    <x-form.input name="summary" label="Summary" :value="$article?->summary" maxlength="300" help="One sentence shown in lists and search." />
                    <x-form.field name="body" id="help-body" label="Text" :required="true" :error-key="'body'" help="Steps, examples, tips, common mistakes and FAQs. Use the image button to add a screenshot.">
                        <textarea id="help-body" name="body" rows="16" @class(['form-control', 'is-invalid' => $errors->has('body')]) data-rich-editor aria-label="Article text"
                            @can('admin.help.media') data-image-upload="{{ route('admin.help.media.store') }}" @endcan data-article="{{ $article?->id }}">{{ old('body', $article?->body_html) }}</textarea>
                    </x-form.field>
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="Settings">
                    <x-form.select name="help_category_id" label="Category" :options="$categories" :value="$article?->help_category_id" :required="true" />
                    <x-form.input name="slug" label="Address" :value="$article?->slug" maxlength="200" help="Shown as /help/address. Leave empty to make one from the title." />
                    <x-form.select name="required_permission_key" label="Who can read it" :options="$viewKeys" :value="$article?->required_permission_key" placeholder="Everyone signed in"
                        help="Readers without this permission never see the article, in lists, search, related guides or by its address." />
                    <x-form.field name="related" id="help-related" label="Related guides" :error-key="'related'" help="Up to 10. Readers see only those they may read.">
                        <select id="help-related" name="related[]" class="form-select" multiple size="6">
                            @foreach ($others as $id => $name)<option value="{{ $id }}" @selected(in_array((string) $id, $selected, true))>{{ $name }}</option>@endforeach
                        </select>
                    </x-form.field>
                </x-section>
                @if ($editing && $media->isNotEmpty())
                    <x-section title="Screenshots" class="mt-3">
                        <ul class="list-unstyled mb-0">
                            @foreach ($media as $m)<li class="py-1 fs-sm"><i class="icon-image" aria-hidden="true"></i> {{ $m->alt_text }}</li>@endforeach
                        </ul>
                    </x-section>
                @endif
            </div>
        </div>
        <x-form.actions>
            <x-button :href="route('admin.help.index')" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">{{ $editing ? 'Save changes' : 'Save draft' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
