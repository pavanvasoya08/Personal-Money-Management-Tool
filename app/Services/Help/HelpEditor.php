<?php

namespace App\Services\Help;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpMedia;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Logging\AuditLogger;
use App\Support\RichText;
use finfo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Managing the Help & Guides Center (A1-11): only the Super Admin (admin.help.* keys are Reserved) creates, edits,
 * publishes and unpublishes articles, manages categories and uploads screenshots. Articles and categories are
 * never deleted: unpublishing removes an article from readers' view, and an empty category can be hidden. Every
 * change is written to the audit log (event and slug, never the text). Help content is application content, not
 * private data.
 */
final class HelpEditor
{
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'unpublished' => 'Unpublished'];

    public const MEDIA_TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public const MEDIA_MAX_KB = 2048;

    public const DISK = 'local';

    public function __construct(private readonly AuditLogger $audit, private readonly PermissionService $permissions) {}

    public function create(User $actor, array $data): HelpArticle
    {
        return DB::transaction(function () use ($actor, $data): HelpArticle {
            $article = new HelpArticle($this->attributes($data, null) + ['status' => 'draft', 'content_updated_at' => now('UTC')]);
            $article->save();
            $this->syncRelated($article, $data['related'] ?? []);
            $this->claimMedia($article);
            $this->audit->log('help.article_created', $actor, null, 'help', ['slug' => $article->slug], 'help_article');

            return $article;
        });
    }

    public function update(User $actor, HelpArticle $article, array $data): HelpArticle
    {
        return DB::transaction(function () use ($actor, $article, $data): HelpArticle {
            $article->fill($this->attributes($data, $article));
            $changed = array_values(array_diff(array_keys($article->getDirty()), ['body_text']));
            if (array_intersect($changed, ['title', 'summary', 'body_html']) !== []) {
                $article->content_updated_at = now('UTC');
            }
            $article->save();
            $relatedChanged = $this->syncRelated($article, $data['related'] ?? []);
            $this->claimMedia($article);
            if ($changed !== [] || $relatedChanged) {
                $this->audit->log('help.article_updated', $actor, null, 'help', ['slug' => $article->slug, 'fields' => [...$changed, ...($relatedChanged ? ['related'] : [])]], 'help_article');
            }

            return $article;
        });
    }

    public function publish(User $actor, HelpArticle $article): void
    {
        $this->setStatus($actor, $article, 'published');
    }

    public function unpublish(User $actor, HelpArticle $article): void
    {
        $this->setStatus($actor, $article, 'unpublished');
    }

    public function createCategory(User $actor, array $data): HelpCategory
    {
        return DB::transaction(function () use ($actor, $data): HelpCategory {
            $category = new HelpCategory($this->categoryAttributes($data, null));
            $category->save();
            $this->audit->log('help.category_created', $actor, null, 'help', ['slug' => $category->slug], 'help_category');

            return $category;
        });
    }

    public function updateCategory(User $actor, HelpCategory $category, array $data): void
    {
        DB::transaction(function () use ($actor, $category, $data): void {
            $category->fill($this->categoryAttributes($data, $category));
            $changed = array_keys($category->getDirty());
            $category->save();
            if ($changed !== []) {
                $this->audit->log('help.category_updated', $actor, null, 'help', ['slug' => $category->slug, 'fields' => $changed], 'help_category');
            }
        });
    }

    /** A screenshot for Help articles (PNG, JPEG or WebP, checked from the content), stored privately. */
    public function uploadMedia(User $actor, UploadedFile $file, string $alt, ?HelpArticle $article): HelpMedia
    {
        $alt = trim($alt);
        if ($alt === '' || mb_strlen($alt) > 255) {
            throw new FinanceRuleViolation('Describe the image in a few words (up to 255 characters) for screen readers.', 'alt_text');
        }
        if (! $file->isValid() || $file->getSize() > self::MEDIA_MAX_KB * 1024) {
            throw new FinanceRuleViolation('Choose an image of up to '.self::MEDIA_MAX_KB.' KB.', 'image');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath()) ?: '';
        if (! array_key_exists($mime, self::MEDIA_TYPES)) {
            throw new FinanceRuleViolation('Choose a PNG, JPEG or WebP image.', 'image');
        }
        $path = 'help-media/'.Str::lower((string) Str::ulid()).'.'.self::MEDIA_TYPES[$mime];
        if (Storage::disk(self::DISK)->putFileAs('help-media', $file, basename($path)) === false) {
            throw new FinanceRuleViolation('The image could not be saved. Try again.', 'image');
        }
        try {
            return DB::transaction(function () use ($actor, $file, $alt, $article, $mime, $path): HelpMedia {
                $media = new HelpMedia([
                    'help_article_id' => $article?->getKey(), 'alt_text' => $alt, 'storage_path' => $path, 'mime_type' => $mime,
                    'size_bytes' => (int) $file->getSize(), 'sha256' => hash_file('sha256', $file->getRealPath()), 'uploaded_by' => $actor->getKey(),
                ]);
                $media->save();
                $this->audit->log('help.media_uploaded', $actor, null, 'help', ['article' => $article?->slug], 'help_media');

                return $media;
            });
        } catch (Throwable $e) {
            Storage::disk(self::DISK)->delete($path);
            throw $e;
        }
    }

    private function setStatus(User $actor, HelpArticle $article, string $status): void
    {
        DB::transaction(function () use ($actor, $article, $status): void {
            if ($article->status === $status) {
                throw new FinanceRuleViolation('This article is already '.strtolower(self::STATUSES[$status]).'.');
            }
            $article->status = $status;
            if ($status === 'published' && $article->published_at === null) {
                $article->published_at = now('UTC');
            }
            $article->save();
            $this->audit->log('help.article_'.$status, $actor, null, 'help', ['slug' => $article->slug], 'help_article');
        });
    }

    /** @return array<string, mixed> */
    private function attributes(array $data, ?HelpArticle $existing): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 200) {
            throw new FinanceRuleViolation('Enter a title of up to 200 characters.', 'title');
        }
        $slug = Str::slug(filled($data['slug'] ?? null) ? (string) $data['slug'] : $title);
        if ($slug === '' || strlen($slug) > 200) {
            throw new FinanceRuleViolation('Use letters, numbers and dashes for the address.', 'slug');
        }
        if (HelpArticle::query()->where('slug', $slug)->when($existing, fn ($q) => $q->whereKeyNot($existing->getKey()))->exists()) {
            throw new FinanceRuleViolation('Another article already uses this address.', 'slug');
        }
        $summary = trim((string) ($data['summary'] ?? ''));
        if (mb_strlen($summary) > 300) {
            throw new FinanceRuleViolation('Keep the summary to 300 characters.', 'summary');
        }
        $category = HelpCategory::query()->whereKey((string) ($data['help_category_id'] ?? ''))->value('id');
        if ($category === null) {
            throw new FinanceRuleViolation('Choose a category.', 'help_category_id');
        }
        $key = filled($data['required_permission_key'] ?? null) ? (string) $data['required_permission_key'] : null;
        if ($key !== null && (! $this->permissions->isCatalogueKey($key) || ! str_ends_with($key, '.view') || str_starts_with($key, 'admin.'))) {
            throw new FinanceRuleViolation('Choose a module view permission from the list.', 'required_permission_key');
        }
        if (mb_strlen((string) ($data['body'] ?? '')) > RichText::MAX_LENGTH) {
            throw new FinanceRuleViolation('This article is too long.', 'body');
        }
        $body = RichText::clean($data['body'] ?? '', 'help');
        if ($body['text'] === '' && ! str_contains($body['html'], '<img')) {
            throw new FinanceRuleViolation('Write the article.', 'body');
        }

        return ['help_category_id' => $category, 'title' => $title, 'slug' => $slug, 'summary' => $summary === '' ? null : $summary,
            'body_html' => $body['html'], 'body_text' => $body['text'], 'required_permission_key' => $key];
    }

    /** Screenshots uploaded before the article was first saved belong to the article that shows them. */
    private function claimMedia(HelpArticle $article): void
    {
        preg_match_all('#/help/media/([0-9A-Za-z]{26})#', (string) $article->body_html, $m);
        if ($m[1] !== []) {
            HelpMedia::query()->whereIn('id', $m[1])->whereNull('help_article_id')->update(['help_article_id' => $article->getKey()]);
        }
    }

    /** @param  mixed  $ids @return bool whether the set changed */
    private function syncRelated(HelpArticle $article, mixed $ids): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', is_array($ids) ? $ids : []), fn ($id) => $id !== (string) $article->getKey())));
        $ids = HelpArticle::query()->whereIn('id', $ids)->pluck('id')->all();
        $result = $article->relatedArticles()->sync(array_slice($ids, 0, 10));

        return array_filter($result) !== [];
    }

    /** @return array<string, mixed> */
    private function categoryAttributes(array $data, ?HelpCategory $existing): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new FinanceRuleViolation('Enter a category name of up to 100 characters.', 'name');
        }
        $slug = $existing?->slug ?? Str::slug($name);
        if ($existing === null && ($slug === '' || HelpCategory::query()->where('slug', $slug)->exists())) {
            throw new FinanceRuleViolation('A category with this name already exists.', 'name');
        }

        return ['name' => $name, 'slug' => $slug, 'sort_order' => max(0, min(999, (int) ($data['sort_order'] ?? 0))), 'is_visible' => (bool) ($data['is_visible'] ?? true)];
    }
}
