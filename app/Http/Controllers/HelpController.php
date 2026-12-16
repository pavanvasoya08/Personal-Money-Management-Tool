<?php

namespace App\Http\Controllers;

use App\Models\HelpCategory;
use App\Models\HelpMedia;
use App\Services\Help\HelpEditor;
use App\Services\Help\HelpLibrary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Help & Guides Center for readers (help.view): categories, search, articles with related guides, and Help
 * images. Everything goes through HelpLibrary, so a guide the reader may not read is simply not found.
 */
class HelpController extends Controller
{
    public function index(Request $request, HelpLibrary $library): View
    {
        $user = $request->user();
        $q = trim((string) $request->query('q'));
        $category = HelpCategory::query()->where('is_visible', true)->where('slug', (string) $request->query('category'))->first();
        $articles = $q !== '' || $category !== null
            ? $library->search($user, $q, $category?->getKey())
            : $library->visible($user)->orderBy('title')->get(['id', 'help_category_id', 'title', 'slug', 'summary', 'content_updated_at']);

        return view('help.index', [
            'q' => $q, 'category' => $category, 'searching' => $q !== '' || $category !== null, 'articles' => $articles,
            'categories' => HelpCategory::query()->where('is_visible', true)->whereIn('id', $library->visible($user)->select('help_category_id'))->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function show(Request $request, HelpLibrary $library, string $slug): View
    {
        $article = $library->find($request->user(), $slug);
        abort_if($article === null, 404);

        return view('help.show', ['article' => $article, 'related' => $library->related($request->user(), $article)]);
    }

    public function media(Request $request, HelpLibrary $library, string $id): StreamedResponse
    {
        $media = HelpMedia::query()->whereKey($id)->first();
        abort_if($media === null || ! $library->mayViewMedia($request->user(), $media), 404);
        $disk = Storage::disk(HelpEditor::DISK);
        abort_unless($disk->exists($media->storage_path), 404);

        return $disk->response($media->storage_path, null, ['Content-Type' => $media->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }
}
