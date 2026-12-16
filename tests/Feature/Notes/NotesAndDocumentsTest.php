<?php

namespace Tests\Feature\Notes;

use App\Jobs\DeleteUserAccount;
use App\Models\Attachment;
use App\Models\Note;
use App\Services\Documents\DocumentManager;
use App\Services\Finance\TransactionManager;
use App\Services\Logging\AuditLogger;
use App\Support\AppSettings;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 13: Personal Finance Notes (MRD Part 20) and attachments / Financial Documents (Parts 14 and 22).
 * Fictional fixtures only; files go to a fake disk.
 */
class NotesAndDocumentsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    private const PDF = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new DateTimeImmutable('2026-06-15 06:00:00', new DateTimeZone('UTC')));
        Storage::fake(DocumentManager::DISK);
    }

    private function pdf(string $name = 'Fixture receipt.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    public function test_a_note_is_cleaned_tagged_linked_searchable_and_private(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $t = $this->record($user, 'expense', '1200.00', $savings);

        $this->actingAs($user)->get('/my/notes/create?link=transaction:'.$t->reference)->assertOk()->assertSee($t->reference);
        $this->post('/my/notes', [
            'title' => 'Fixture tax plan', 'body' => '<p>Claim <strong>80C</strong><script>alert(1)</script> <a href="javascript:alert(1)">x</a></p><ol><li data-list="bullet">PPF</li></ol><p onclick="x()">Done</p>',
            'tags' => 'Tax, tax, Fixture PPF', 'new_category' => 'Fixture Tax', 'is_pinned' => '1', 'link' => 'transaction:'.$t->reference,
        ])->assertRedirect();
        $note = Note::query()->ownedBy($user)->sole();
        $this->assertSame('NTE-000001', $note->reference);
        $this->assertStringNotContainsString('script', $note->body_html);
        $this->assertStringNotContainsString('javascript', $note->body_html);
        $this->assertStringNotContainsString('onclick', $note->body_html);
        $this->assertStringContainsString('<ul><li>PPF</li></ul>', $note->body_html);
        $this->assertStringContainsString('PPF', $note->body_text);
        $this->assertTrue($note->is_pinned);
        $this->assertSame(2, DB::table('taggables')->where('taggable_type', 'note')->where('taggable_id', $note->id)->count(), 'Tags are unique ignoring case.');
        $this->assertSame(1, DB::table('note_links')->where('note_id', $note->id)->where('linkable_type', 'transaction')->where('linkable_id', $t->id)->count());

        $this->get('/my/notes/'.$note->reference)->assertOk()->assertSee('<strong>80C</strong>', false)->assertSee($t->reference);
        $this->get('/my/transactions/'.$t->reference)->assertOk()->assertSee('Fixture tax plan');
        $this->get('/my/notes?q=PPF')->assertOk()->assertSee('Fixture tax plan');
        $this->get('/my/notes?q=nothing-like-this')->assertOk()->assertDontSee('Fixture tax plan');
        $this->assertSame(0, DB::table('activity_logs')->where('record_reference', $note->reference)->where('changes', 'like', '%80C%')->count(), 'The log never holds the text.');

        // Another user (any type) cannot open, edit or link to it, nor link their note to this user's records.
        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other)->get('/my/notes/'.$note->reference)->assertNotFound();
            $this->put('/my/notes/'.$note->reference, ['title' => 'x'])->assertNotFound();
        }
        $other = $this->makeUser();
        $this->flushSession();
        $this->actingAs($other)->post('/my/notes', ['title' => 'Mine', 'body' => 'plain'])->assertRedirect();
        $theirs = Note::query()->ownedBy($other)->sole();
        $this->post('/my/notes/'.$theirs->reference.'/links', ['link_type' => 'transaction', 'link_reference' => $t->reference])->assertSessionHasErrors('link');
        $this->assertSame(0, DB::table('note_links')->where('note_id', $theirs->id)->count());
    }

    public function test_note_recycle_bin_and_permanent_deletion_remove_links_tags_and_files(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $this->actingAs($user)->post('/my/notes', ['title' => 'Fixture note', 'body' => "Line one\n\nLine two", 'tags' => 'fixture']);
        $note = Note::query()->ownedBy($user)->sole();
        $this->assertSame('<p>Line one</p><p>Line two</p>', $note->body_html, 'Plain text from the form without JavaScript.');
        $this->post('/my/notes/'.$note->reference.'/links', ['link_type' => 'account', 'link_reference' => $savings->reference])->assertRedirect();
        $this->post('/my/documents', ['file' => $this->pdf(), 'attach_to' => 'note:'.$note->reference, 'return' => 'record'])->assertRedirect();
        $file = Attachment::query()->ownedBy($user)->sole();
        Storage::disk(DocumentManager::DISK)->assertExists($file->storage_path);

        $this->delete('/my/notes/'.$note->reference)->assertRedirect();
        $this->get('/my/notes')->assertDontSee('Fixture note');
        $this->get('/my/notes?view=deleted')->assertSee('Fixture note');
        $this->post('/my/notes/'.$note->reference.'/restore')->assertRedirect();
        $this->assertNull($note->refresh()->deleted_at);
        $this->delete('/my/notes/'.$note->reference)->assertRedirect();
        $this->delete('/my/notes/'.$note->reference.'/permanent')->assertRedirect();

        $this->assertFalse(DB::table('notes')->where('id', $note->id)->exists());
        $this->assertSame(0, DB::table('note_links')->where('note_id', $note->id)->count());
        $this->assertSame(0, DB::table('taggables')->where('taggable_id', $note->id)->count());
        $this->assertFalse(DB::table('attachments')->where('id', $file->id)->exists());
        Storage::disk(DocumentManager::DISK)->assertMissing($file->storage_path);
        $this->assertSame('10000.00', $this->balanceOf($savings), 'Notes never touch balances.');
    }

    public function test_documents_are_checked_by_content_stored_privately_and_downloaded_only_by_the_owner(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/documents', ['file' => $this->pdf('Fixture statement.pdf'), 'document_type' => 'statement', 'document_date' => '2026-05-31'])->assertRedirect();
        $file = Attachment::query()->ownedBy($user)->sole();
        $this->assertSame(['ATT-000001', 'application/pdf', 'statement', true, null], [$file->reference, $file->mime_type, $file->document_type, $file->is_financial_document, $file->attachable_type]);
        $this->assertStringNotContainsString('Fixture statement', $file->storage_path, 'Never the original name on disk.');
        $this->assertSame(hash('sha256', self::PDF), $file->sha256);
        $this->get('/my/documents')->assertOk()->assertSee('Fixture statement');

        $response = $this->get('/my/documents/'.$file->reference.'/download')->assertOk();
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame(self::PDF, $response->streamedContent());
        $this->assertSame(1, DB::table('activity_logs')->where('event_type', 'documents.downloaded')->where('record_reference', $file->reference)->count());
        $this->get('/my/documents/'.$file->reference.'/preview')->assertNotFound();

        // A text file named .pdf, and an executable type, are refused.
        $this->post('/my/documents', ['file' => UploadedFile::fake()->createWithContent('fake.pdf', 'just text')])->assertSessionHasErrors('file');
        $this->post('/my/documents', ['file' => UploadedFile::fake()->createWithContent('page.html', '<html><script>x</script></html>')])->assertSessionHasErrors('file');
        // The size limit comes from Application Settings.
        DB::table('application_settings')->updateOrInsert(['key' => 'documents.max_size_kb'], ['value' => json_encode(256), 'updated_at' => now('UTC')]);
        AppSettings::flush();
        $this->post('/my/documents', ['file' => UploadedFile::fake()->createWithContent('big.pdf', self::PDF.str_repeat('0', 300 * 1024))])->assertSessionHasErrors('file');
        $this->assertSame(1, Attachment::query()->ownedBy($user)->count());

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other)->get('/my/documents/'.$file->reference.'/download')->assertNotFound();
            $this->get('/my/documents/'.$file->reference)->assertNotFound();
        }
    }

    public function test_files_attached_to_a_record_go_with_its_permanent_deletion(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $t = $this->record($user, 'expense', '800.00', $savings);
        $this->actingAs($user)->post('/my/documents', ['file' => $this->pdf(), 'attach_to' => 'transaction:'.$t->reference, 'return' => 'record'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $file = Attachment::query()->ownedBy($user)->sole();
        $this->assertSame(['transaction', $t->id, false], [$file->attachable_type, $file->attachable_id, $file->is_financial_document]);
        $this->get('/my/transactions/'.$t->reference)->assertOk()->assertSee($file->reference);
        $this->get('/my/documents')->assertDontSee($file->reference); // not in the library unless marked
        $this->get('/my/documents?show=all')->assertSee($file->reference);

        // Another user's record cannot be used as the target.
        $other = $this->makeUser();
        $this->flushSession();
        $this->actingAs($other)->post('/my/documents', ['file' => $this->pdf(), 'attach_to' => 'transaction:'.$t->reference])->assertSessionHasErrors('attach_to');

        // Soft deletion keeps the file; permanent deletion of the transaction removes it.
        app(TransactionManager::class)->delete($user, $t);
        $this->assertTrue(DB::table('attachments')->where('id', $file->id)->exists());
        app(TransactionManager::class)->forceDelete($user, $t->refresh());
        $this->assertFalse(DB::table('attachments')->where('id', $file->id)->exists());
        Storage::disk(DocumentManager::DISK)->assertMissing($file->storage_path);
    }

    public function test_account_deletion_removes_notes_documents_and_their_files(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/notes', ['title' => 'Fixture note', 'body' => 'x', 'tags' => 'fixture']);
        $this->post('/my/documents', ['file' => $this->pdf()]);
        $this->post('/my/reminders', ['title' => 'Fixture reminder', 'due_date' => '2026-06-20']);
        $path = Attachment::query()->ownedBy($user)->value('storage_path');

        (new DeleteUserAccount((string) $user->id, null))->handle(app(AuditLogger::class));

        $this->assertFalse(DB::table('users')->where('id', $user->id)->exists());
        foreach (['notes', 'attachments', 'reminders', 'tags', 'taggables', 'note_categories'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
        Storage::disk(DocumentManager::DISK)->assertMissing($path);
    }
}
