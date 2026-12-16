<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpMedia;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Help\HelpEditor;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Help & Guides management (A1-11; admin.help.* keys, Reserved for the Super Admin). Articles are drafted,
 * published and unpublished, never deleted; categories are renamed, reordered and hidden. Audited in HelpEditor.
 */
class HelpController extends Controller
{
    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), HelpEditor::STATUSES) ? (string) $request->query('status') : null;
        $q = trim((string) $request->query('q'));
        $articles = HelpArticle::query()->with('helpCategory')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w->where('title', 'like', '%'.addcslashes($q, '\\%_').'%')->orWhere('slug', 'like', '%'.addcslashes($q, '\\%_').'%')))
            ->orderBy('title')->paginate(50)->withQueryString();

        return view('admin.help.index', ['articles' => $articles, 'status' => $status]);
    }

    public function create(): View
    {
        return view('admin.help.form', ['article' => null] + $this->formData(null));
    }

    public function store(Request $request, HelpEditor $editor): RedirectResponse
    {
        $data = $this->input($request);

        return $this->attempt(fn () => $editor->create($request->user(), $data),
            fn (HelpArticle $a) => redirect()->route('admin.help.edit', $a->getKey())->with('toasts', [['title' => 'Draft saved', 'message' => 'Publish it when it is ready for readers.', 'tone' => 'success']]));
    }

    public function edit(string $id): View
    {
        $article = HelpArticle::query()->findOrFail($id);

        return view('admin.help.form', ['article' => $article] + $this->formData($article));
    }

    public function update(Request $request, HelpEditor $editor, string $id): RedirectResponse
    {
        $article = HelpArticle::query()->findOrFail($id);
        $data = $this->input($request);

        return $this->attempt(fn () => $editor->update($request->user(), $article, $data),
            fn () => back()->with('toasts', [['title' => 'Article saved', 'message' => $article->status === 'published' ? 'Readers see the change now.' : null, 'tone' => 'success']]));
    }

    public function publish(Request $request, HelpEditor $editor, string $id): RedirectResponse
    {
        $article = HelpArticle::query()->findOrFail($id);

        return $this->attempt(fn () => $editor->publish($request->user(), $article),
            fn () => back()->with('toasts', [['title' => 'Published', 'message' => 'Readers with access to its module can read it.', 'tone' => 'success']]));
    }

    public function unpublish(Request $request, HelpEditor $editor, string $id): RedirectResponse
    {
        $article = HelpArticle::query()->findOrFail($id);

        return $this->attempt(fn () => $editor->unpublish($request->user(), $article),
            fn () => back()->with('toasts', [['title' => 'Unpublished', 'message' => 'Readers no longer see it. It is kept and can be published again.', 'tone' => 'success']]));
    }

    public function categories(): View
    {
        return view('admin.help.categories', [
            'categories' => HelpCategory::query()->orderBy('sort_order')->orderBy('name')->get(),
            'counts' => DB::table('help_articles')->groupBy('help_category_id')->selectRaw('help_category_id, COUNT(*) AS n')->pluck('n', 'help_category_id'),
        ]);
    }

    public function storeCategory(Request $request, HelpEditor $editor): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'sort_order' => ['nullable', 'integer', 'between:0,999']]);

        return $this->attempt(fn () => $editor->createCategory($request->user(), $data + ['is_visible' => true]),
            fn () => back()->with('toasts', [['title' => 'Category added', 'tone' => 'success']]));
    }

    public function updateCategory(Request $request, HelpEditor $editor, string $id): RedirectResponse
    {
        $category = HelpCategory::query()->findOrFail($id);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'sort_order' => ['nullable', 'integer', 'between:0,999']]);

        return $this->attempt(fn () => $editor->updateCategory($request->user(), $category, $data + ['is_visible' => $request->boolean('is_visible')]),
            fn () => back()->with('toasts', [['title' => 'Category saved', 'tone' => 'success']]));
    }

    /** Screenshot upload from the article editor: returns the image URL to insert. */
    public function storeMedia(Request $request, HelpEditor $editor): JsonResponse|RedirectResponse
    {
        $request->validate(['image' => ['required', 'file', 'max:'.HelpEditor::MEDIA_MAX_KB], 'alt_text' => ['required', 'string', 'max:255'], 'article' => ['nullable', 'string', 'size:26']]);
        $article = $request->filled('article') ? HelpArticle::query()->find((string) $request->input('article')) : null;
        try {
            $media = $editor->uploadMedia($request->user(), $request->file('image'), (string) $request->input('alt_text'), $article);
        } catch (FinanceRuleViolation $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->withErrors([$e->field => $e->getMessage()]);
        }
        $url = route('help.media', $media->getKey(), false);

        return $request->expectsJson() ? response()->json(['url' => $url, 'alt' => $media->alt_text])
            : back()->with('toasts', [['title' => 'Image uploaded', 'message' => 'Insert it from the editor.', 'tone' => 'success']]);
    }

    /** @return array<string, mixed> */
    private function formData(?HelpArticle $article): array
    {
        return [
            'categories' => HelpCategory::query()->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all(),
            'others' => HelpArticle::query()->when($article, fn ($q) => $q->whereKeyNot($article->getKey()))->orderBy('title')->pluck('title', 'id')->all(),
            'related' => $article ? $article->relatedArticles()->pluck('help_articles.id')->all() : [],
            'media' => $article ? HelpMedia::query()->where('help_article_id', $article->getKey())->latest()->get() : collect(),
            'viewKeys' => DB::table('permissions')->where('scope', 'own')->where('key', 'like', '%.view')->orderBy('key')->pluck('description', 'key')->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:300'],
            'help_category_id' => ['required', 'string', 'size:26'],
            'required_permission_key' => ['nullable', 'string', 'max:100'],
            'body' => ['required', 'string'],
            'related' => ['nullable', 'array', 'max:10'],
            'related.*' => ['string', 'size:26'],
        ]);
    }

    private function attempt(Closure $work, Closure $onSuccess): RedirectResponse
    {
        try {
            $result = $work();
        } catch (FinanceRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        }

        return $onSuccess($result);
    }
}
