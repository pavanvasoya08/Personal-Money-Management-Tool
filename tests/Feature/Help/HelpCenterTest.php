<?php

namespace Tests\Feature\Help;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpMedia;
use App\Models\Role;
use App\Services\Authorization\PermissionService;
use App\Services\Help\HelpEditor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\DatabaseTestCase;

/**
 * Phase 13: Help & Guides Center (MRD Part 21; A1-11). Readers see only published guides of modules they may use,
 * in every route; only the Super Admin manages them; nothing is ever deleted.
 */
class HelpCenterTest extends DatabaseTestCase
{
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(HelpEditor::DISK);
    }

    /** A Regular User whose role lacks one view permission. */
    private function readerWithout(string $key)
    {
        $role = Role::query()->create(['name' => 'Fixture without '.$key, 'slug' => 'fixture-'.str_replace('.', '-', $key), 'user_type' => 'regular', 'is_system' => false]);
        foreach (DB::table('permissions')->where('scope', 'own')->where('key', '<>', $key)->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $user = $this->makeUser();
        $user->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();

        return $user->refresh();
    }

    public function test_starter_guides_install_once_and_readers_see_only_what_they_may_read(): void
    {
        Artisan::call('pmm:help-guides');
        $this->assertSame(21, HelpArticle::query()->where('status', 'published')->count());
        Artisan::call('pmm:help-guides');
        $this->assertSame(21, HelpArticle::query()->count(), 'Running it again adds nothing.');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'help.guides_installed')->count());

        $reader = $this->readerWithout('loans.view');
        $this->actingAs($reader)->get('/help')->assertOk()->assertSee('Recording transactions')->assertDontSee('Lending, borrowing and EMI');
        $this->get('/help?q=EMI')->assertOk()->assertDontSee('Lending, borrowing and EMI');
        $this->get('/help/lending-borrowing-and-emi')->assertNotFound();
        $this->get('/help/subscriptions-and-recurring')->assertOk()->assertDontSee('Lending, borrowing and EMI', false);
        $this->get('/help/reminders')->assertOk()->assertSee('Last updated');

        // Unpublished or in a hidden category: gone for readers, kept in the database.
        HelpArticle::query()->where('slug', 'reminders')->update(['status' => 'unpublished']);
        $this->get('/help/reminders')->assertNotFound();
        HelpCategory::query()->where('slug', 'money-in-and-out')->update(['is_visible' => false]);
        $this->get('/help/recording-transactions')->assertNotFound();
        $this->assertSame(21, HelpArticle::query()->count());

        // No contextual Help link in the page header any more (owner-approved design canvas); guides open from Help & Guides.
        $this->get('/my/notes')->assertOk()->assertDontSee('/help/notes-and-documents', false);
        $this->get('/help')->assertOk()->assertSee('/help/notes-and-documents', false);
    }

    public function test_only_the_super_admin_manages_articles_and_every_change_is_audited(): void
    {
        $category = HelpCategory::query()->create(['name' => 'Fixture guides', 'slug' => 'fixture-guides', 'sort_order' => 1, 'is_visible' => true]);
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->post('/admin/help', [
            'title' => 'Fixture guide', 'summary' => 'A fixture.', 'help_category_id' => $category->id,
            'body' => '<h2>Steps</h2><p>Do this<script>alert(1)</script></p><img src="https://example.test/x.png"><img src="data:image/png;base64,AAAA">',
        ])->assertRedirect();
        $article = HelpArticle::query()->where('slug', 'fixture-guide')->sole();
        $this->assertSame('draft', $article->status);
        $this->assertStringNotContainsString('script', $article->body_html);
        $this->assertStringNotContainsString('<img', $article->body_html, 'Only Help media images are kept.');

        $reader = $this->makeUser();
        $this->flushSession();
        $this->actingAs($reader)->get('/help/fixture-guide')->assertNotFound();

        // Screenshot upload, then the article shows it.
        $this->flushSession();
        $this->actingAs($super)->postJson('/admin/help/media', ['image' => UploadedFile::fake()->createWithContent('shot.png', base64_decode(self::PNG)), 'alt_text' => 'Fixture screen', 'article' => $article->id])
            ->assertOk()->assertJsonStructure(['url']);
        $media = HelpMedia::query()->sole();
        $this->postJson('/admin/help/media', ['image' => UploadedFile::fake()->createWithContent('shot.png', '<svg onload="x"></svg>'), 'alt_text' => 'Bad'])->assertStatus(422);
        $this->put('/admin/help/'.$article->id, ['title' => 'Fixture guide', 'help_category_id' => $category->id, 'body' => '<p>See</p><img src="/help/media/'.$media->id.'" alt="Fixture screen">'])->assertRedirect();
        $this->assertStringContainsString('/help/media/'.$media->id, $article->refresh()->body_html);
        $this->post('/admin/help/'.$article->id.'/publish')->assertRedirect();
        $this->assertSame('published', $article->refresh()->status);

        $this->flushSession();
        $this->actingAs($reader)->get('/help/fixture-guide')->assertOk()->assertSee('Fixture guide');
        $this->get('/help/media/'.$media->id)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->flushSession();
        $this->actingAs($super)->post('/admin/help/'.$article->id.'/unpublish')->assertRedirect();
        $this->flushSession();
        $this->actingAs($reader)->get('/help/fixture-guide')->assertNotFound();
        $this->get('/help/media/'.$media->id)->assertNotFound();

        foreach (['help.article_created', 'help.article_updated', 'help.media_uploaded', 'help.article_published', 'help.article_unpublished'] as $event) {
            $this->assertSame(1, DB::table('audit_logs')->where('event', $event)->count(), $event);
        }
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'help.%')->where('metadata', 'like', '%Do this%')->count(), 'The text is never logged.');

        // Nobody else manages Help; there is no delete route.
        foreach (['regular', 'admin'] as $type) {
            $other = $this->makeUser($type);
            $this->flushSession();
            $response = $this->actingAs($other)->get('/admin/help');
            $this->assertContains($response->getStatusCode(), [403, 404], $type);
            $this->assertContains($this->post('/admin/help/'.$article->id.'/publish')->getStatusCode(), [403, 404], $type);
        }
        $this->flushSession();
        $this->actingAs($super)->delete('/admin/help/'.$article->id)->assertStatus(405);
        $this->assertTrue(HelpArticle::query()->whereKey($article->id)->exists());
    }
}
