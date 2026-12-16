<?php

namespace Tests\Feature\Logs;

use App\Models\Export;
use App\Services\Authorization\PermissionService;
use App\Services\Documents\DocumentManager;
use App\Services\Exports\Exporter;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 14: My Activity Log, the administrators' activity, login and audit screens with their filters and
 * exports, the user activity and security summary, and the integrity check (MRD Part 24; A1-14).
 */
class ActivityLogsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new DateTimeImmutable('2026-06-15 06:00:00', new DateTimeZone('UTC')));
        Storage::fake(DocumentManager::DISK);
        Queue::fake();
    }

    public function test_my_activity_is_filtered_private_and_exportable(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '1000.00');
        $t = $this->record($user, 'expense', '10.00', $savings);
        $this->actingAs($user)->get('/account/activity')->assertOk()->assertSee($t->reference);
        $this->get('/account/activity?area=transactions')->assertOk()->assertSee($t->reference);
        $this->get('/account/activity?area=nothing_here')->assertOk()->assertSee('No activity matches');
        $this->get('/account/activity?from=2026-06-16')->assertOk()->assertSee('No activity matches');
        $this->get('/account/activity?to=2026-06-15&result=success')->assertOk()->assertSee($t->reference);

        $this->post('/my/exports', ['report' => 'my_activity', 'format' => 'csv', 'area' => 'transactions', 'q' => 'free text is dropped'])->assertRedirect('/my/exports');
        $export = Export::query()->ownedBy($user)->sole();
        $this->assertSame(['my_activity', ['area' => 'transactions']], [$export->report_type, $export->parameters]);
        app(Exporter::class)->generate((string) $export->id);
        $csv = Storage::disk('local')->get($export->refresh()->storage_path);
        $this->assertStringContainsString($t->reference, $csv);
        $this->assertStringNotContainsString('10.00', $csv, 'Values are never in the log.');

        $other = $this->makeUser();
        $this->flushSession();
        $this->actingAs($other)->get('/account/activity')->assertOk()->assertDontSee($t->reference);
    }

    public function test_administrators_see_four_fields_with_filters_exports_and_a_summary(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/documents', ['file' => UploadedFile::fake()->createWithContent('Fixture bank statement.pdf', "%PDF-1.4\n%%EOF\n")]);
        $file = DB::table('attachments')->where('user_id', $user->id)->first();
        $this->get('/my/documents/'.$file->reference.'/download')->assertOk();

        $super = $this->makeUser('super_admin');
        $this->flushSession();
        $this->actingAs($super)->get('/admin/activity?event=documents.downloaded')->assertOk()->assertSee('Documents downloaded')->assertSee('document.pdf')->assertDontSee('Fixture bank statement');
        $this->get('/admin/activity?event=documents.downloaded&from=2026-06-16')->assertOk()->assertSee('No events match');
        $this->get('/admin/login-history?event=login_success&from=2026-06-15&to=2026-06-15')->assertOk();
        $this->get('/admin/audit?event=admin.activity_viewed')->assertOk();
        $this->get('/admin')->assertOk()->assertSee('User activity and security, last 7 days');

        $this->post('/my/exports', ['report' => 'admin_activity', 'format' => 'csv', 'event' => 'documents.downloaded'])->assertRedirect('/my/exports');
        $export = Export::query()->ownedBy($super)->where('report_type', 'admin_activity')->sole();
        app(Exporter::class)->generate((string) $export->id);
        $csv = Storage::disk('local')->get($export->refresh()->storage_path);
        $this->assertStringContainsString($user->reference, $csv);
        $this->assertStringNotContainsString('Fixture bank statement', $csv);
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'admin.activity_exported')->count());

        // An Admin granted activity view but not export (the N-8 defaults): the export is refused.
        $admin = $this->makeUser('admin');
        DB::table('admin_permission_grants')->insert(['user_id' => $admin->id, 'permission_id' => DB::table('permissions')->where('key', 'admin.activity.view')->value('id'), 'granted_by' => $super->id, 'granted_at' => now('UTC')]);
        app(PermissionService::class)->flush();
        $this->flushSession();
        $this->actingAs($admin)->get('/admin/activity')->assertOk()->assertDontSee('name="report" value="admin_activity"', false);
        $this->post('/my/exports', ['report' => 'admin_activity', 'format' => 'csv']);
        $this->assertSame(0, Export::query()->ownedBy($admin)->count());
    }

    public function test_the_integrity_check_is_read_only_and_reports_problems(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '1000.00');
        $this->record($user, 'expense', '10.00', $savings);
        $this->assertSame(0, Artisan::call('pmm:check-integrity'));
        $this->assertStringContainsString('No integrity problems found.', Artisan::output());

        $this->actingAs($user)->post('/my/notes', ['title' => 'Fixture', 'body' => 'x']);
        DB::table('note_links')->insert(['id' => '01FIXTURELINK0000000000001', 'user_id' => $user->id, 'note_id' => DB::table('notes')->value('id'), 'linkable_type' => 'goal', 'linkable_id' => '01FIXTUREGONE0000000000001', 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        $before = DB::table('note_links')->count();
        $this->assertSame(1, Artisan::call('pmm:check-integrity'));
        $this->assertStringContainsString('1 problem(s) found. Nothing was changed.', Artisan::output());
        $this->assertSame($before, DB::table('note_links')->count());
    }
}
