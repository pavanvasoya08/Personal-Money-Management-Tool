<?php

namespace App\Services\Help;

use App\Models\HelpArticle;
use App\Models\HelpMedia;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reading the Help & Guides Center (MRD Part 21; help.view). A reader sees an article only when it is published,
 * its category is visible, and its required permission key (if any) is one the reader holds. The same filter is
 * applied to the list, search, related guides, contextual help links, direct URLs and Help images, on the server,
 * so a guide for a module the reader cannot use never appears and its URL is simply not found.
 */
final class HelpLibrary
{
    public function __construct(private readonly PermissionService $permissions) {}

    /** @return Builder<HelpArticle> */
    public function visible(User $user): Builder
    {
        $keys = $this->permissions->keysFor($user);

        return HelpArticle::query()->where('status', 'published')
            ->whereHas('helpCategory', fn ($q) => $q->where('is_visible', true))
            ->where(fn ($q) => $q->whereNull('required_permission_key')->orWhereIn('required_permission_key', $keys === [] ? [''] : $keys));
    }

    public function find(User $user, string $slug): ?HelpArticle
    {
        return $this->visible($user)->with('helpCategory')->where('slug', $slug)->first();
    }

    /** @return Collection<int, HelpArticle> */
    public function search(User $user, string $term, ?string $categoryId = null): Collection
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($term)).'%';

        return $this->visible($user)->with('helpCategory')
            ->when($categoryId, fn ($q) => $q->where('help_category_id', $categoryId))
            ->when(trim($term) !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('body_text', 'like', $like)))
            ->orderBy('title')->limit(100)->get();
    }

    /** @return Collection<int, HelpArticle> */
    public function related(User $user, HelpArticle $article): Collection
    {
        $ids = $article->relatedArticles()->pluck('help_articles.id');

        return $this->visible($user)->whereIn('id', $ids)->orderBy('title')->get(['id', 'title', 'slug', 'summary']);
    }

    /** The guide for the page the reader is on (config pmm-help.contextual), if they may read it. */
    public function forRoute(User $user, ?string $route): ?HelpArticle
    {
        $slug = $route === null ? null : (config('pmm-help.contextual')[$route] ?? null);
        if ($slug === null || ! $this->permissions->allows($user, 'help.view')) {
            return null;
        }

        return $this->visible($user)->where('slug', $slug)->first(['id', 'slug', 'title']);
    }

    /** Help images: readers see those of articles they may read; Help managers see all. */
    public function mayViewMedia(User $user, HelpMedia $media): bool
    {
        if ($this->permissions->allows($user, 'admin.help.view_all')) {
            return true;
        }

        return $media->help_article_id !== null && $this->visible($user)->whereKey($media->help_article_id)->exists();
    }
}
