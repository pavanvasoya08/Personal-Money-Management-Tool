<?php

namespace Tests\Feature\Reporting;

use App\Jobs\GenerateExport;
use App\Models\Export;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\User;
use App\Services\Authorization\PermissionService;
use App\Services\Exports\Exporter;
use App\Services\Finance\AccountManager;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\LoanManager;
use App\Services\Reporting\AnnualReview;
use App\Services\Reporting\Breakdown;
use App\Services\Reporting\MonthComparison;
use App\Services\Reporting\NetWorth;
use App\Support\Money;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;
use Tests\Feature\Obligations\ObligationTestHelpers;

/**
 * Phase 11: smart reports, expense analytics, month-to-month comparison, the annual review and background
 * exports (Financial Calculation Rules, "Reports, analytics and comparisons"; R-8). Fictional fixtures only.
 */
class ReportsAndExportsTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new DateTimeImmutable('2026-06-15 06:00:00', new DateTimeZone('UTC')));
        Storage::fake(Exporter::DISK);
    }

    /** A user with income and expenses in May and June 2026, split, refund, card, contact and payment methods. */
    private function activity(): array
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '50000.00');
        $card = $this->creditCard($user);
        $food = $this->category($user, 'expense', 'Fixture Food');
        $groceries = $this->makeCategory($user, 'Fixture Groceries', 'expense');
        DB::table('categories')->where('id', $groceries->id)->update(['parent_id' => $food->id]);
        $travel = $this->category($user, 'expense', 'Fixture Travel');
        $salary = $this->category($user, 'income', 'Fixture Salary');
        $method = PaymentMethod::query()->where('is_active', true)->orderBy('name')->first();

        $this->record($user, 'income', '40000', $savings, $salary, '2026-05-01T09:00');
        $g = $this->record($user, 'expense', '1200', $savings, $groceries, '2026-05-10T10:30');
        DB::table('transactions')->where('id', $g->id)->update(['payment_method_id' => $method->id, 'contact_id' => $this->contact($user, 'Fixture Grocer')->id]);
        $this->record($user, 'expense', '800', $card, $travel, '2026-05-12T10:30');
        $this->recordSplit($user, 'expense', '1000', $savings, [[$food, '600'], [$travel, '400']], '2026-06-02T10:00');
        $this->refund($user, $g, '200', when: '2026-06-04T10:00');
        $this->record($user, 'income', '45000', $savings, $salary, '2026-06-01T09:00');
        $this->record($user, 'expense', '999', $savings, $travel, '2026-06-05T09:00', 'pending');

        return compact('user', 'savings', 'card', 'food', 'groceries', 'travel', 'salary', 'method');
    }

    public function test_every_grouping_adds_up_to_the_period_totals(): void
    {
        ['user' => $user, 'method' => $method] = $this->activity();
        $totals = app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-06-30');
        $this->assertSame(['85000.00', '2800.00'], [$totals['income'], $totals['expense']]);

        foreach (array_keys(Breakdown::DIMENSIONS) as $dimension) {
            foreach (['income', 'expense'] as $kind) {
                $rows = app(Breakdown::class)->for($user, $kind, $dimension, '2026-05-01', '2026-06-30');
                $sum = array_reduce($rows, fn ($s, $r) => Money::add($s, $r['amount']), '0.00');
                $this->assertSame($totals[$kind], $sum, "{$kind} by {$dimension} adds up to the total.");
            }
        }
        $main = array_column(app(Breakdown::class)->for($user, 'expense', 'category', '2026-05-01', '2026-06-30'), 'amount', 'name');
        $this->assertSame(['Fixture Food' => '1600.00', 'Fixture Travel' => '1200.00'], $main, 'Groceries (1,200 − 200 refund) roll into Food with the split part 600.');
        $sub = array_column(app(Breakdown::class)->for($user, 'expense', 'subcategory', '2026-05-01', '2026-06-30'), 'amount', 'name');
        $this->assertSame('1000.00', $sub['Fixture Food › Fixture Groceries']);
        $byMethod = array_column(app(Breakdown::class)->for($user, 'expense', 'payment_method', '2026-05-01', '2026-06-30'), 'amount', 'name');
        $this->assertSame(['1000.00', '1800.00'], [$byMethod[$method->name], $byMethod['Not recorded']], 'The refund counts under its expense\'s method.');
        $byContact = array_column(app(Breakdown::class)->for($user, 'expense', 'contact', '2026-05-01', '2026-06-30'), 'amount', 'name');
        $this->assertSame('1000.00', $byContact['Fixture Grocer']);

        $this->actingAs($user)->get('/my/reports?period=custom&from=2026-05-01&to=2026-06-30&group=payment_method')->assertOk()
            ->assertSee('₹85,000.00')->assertSee('₹2,800.00')->assertSee($method->name);
        $this->get('/my/reports?kind=statement&period=month&at=2026-06-01')->assertOk()->assertSee('Pending')->assertSee('Split');
        $this->get('/my/analytics?period=fy&at=2026-06-01')->assertOk()->assertSee('Fixture Food')->assertSee('Largest expenses');
    }

    public function test_month_comparison_follows_the_rule_and_shows_new(): void
    {
        ['user' => $user] = $this->activity();
        [$june, $may] = MonthComparison::months(['month' => '2026-06'], (string) $user->id);
        $this->assertSame(['June 2026', 'May 2026'], [$june->label, $may->label], 'The default comparison is the month before.');
        $c = app(MonthComparison::class)->compare($user, $june, $may);

        // Income 45,000 vs 40,000: +5,000, +12.5%. Net expense 800 vs 2,000: −1,200, −60.0%.
        $this->assertSame(['45000.00', '40000.00', '5000.00', '12.5'], array_values(array_intersect_key($c['totals']['income'], array_flip(['current', 'previous', 'change', 'percent']))));
        $this->assertSame(['800.00', '2000.00', '-1200.00', '-60.0'], array_values(array_intersect_key($c['totals']['expense'], array_flip(['current', 'previous', 'change', 'percent']))));
        $food = collect($c['expense'])->firstWhere('name', 'Fixture Food');
        $this->assertSame(['400.00', '1200.00'], [$food['current'], $food['previous']], 'June: split 600 − refund 200; May: groceries 1,200.');

        [$july] = MonthComparison::months(['month' => '2026-07', 'with' => '2026-04'], (string) $user->id);
        $empty = app(MonthComparison::class)->compare($user, MonthComparison::month('2026-06'), MonthComparison::month('2026-04'));
        $this->assertNull($empty['totals']['income']['percent'], 'Compared with ₹0 the change is "new".');
        $this->assertSame('July 2026', $july->label);

        $this->actingAs($user)->get('/my/month-comparison?month=2026-06&with=2026-04')->assertOk()->assertSee('new')->assertSee('June 2026');
    }

    public function test_the_annual_review_and_net_worth_on_a_date(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00', '2026-03-01');
        $this->record($user, 'income', '40000', $savings, null, '2026-04-10T10:00');
        $this->record($user, 'expense', '2100', $savings, null, '2026-05-10T10:00');
        app(LoanManager::class)->create($user, [
            'direction' => 'lent', 'contact_id' => $this->contact($user)->id, 'principal' => '12000', 'account' => 'account:'.$savings->id,
            'occurred_at' => '2026-05-02T10:00', 'interest_type' => 'none',
        ]);

        $review = app(AnnualReview::class);
        $year = $review->year(['type' => 'fy', 'year' => '2026'], (string) $user->id);
        $this->assertSame(['2026-04-01', '2027-03-31'], [$year['period']->start, $year['period']->end]);
        $r = $review->for($user, $year['period']);

        $this->assertSame(['100000.00', '137900.00'], [$r['net_worth']['start'], $r['net_worth']['end']]);
        $this->assertSame($r['totals']['net'], $r['net_worth']['change'], 'Over a period the change in net worth equals savings (no opening-balance adjustments).');
        $this->assertSame(app(NetWorth::class)->for($user)['net_worth'], app(NetWorth::class)->at($user, '2026-06-15')['net_worth'], 'Net worth today, both ways.');
        $this->assertSame('140000.00', app(NetWorth::class)->at($user, '2026-05-01')['net_worth'], 'After the April income.');
        $this->assertSame('12000.00', app(NetWorth::class)->at($user, '2026-05-02')['groups']['receivables']['total'], 'Lending moves money between assets.');
        $this->assertSame('0.00', app(NetWorth::class)->at($user, '2026-02-28')['net_worth'], 'Before the account was opened nothing counts.');
        $this->assertCount(12, $r['months']);

        $this->actingAs($user)->get('/my/annual-review?type=fy&year=2026')->assertOk()->assertSee('FY 2026-27')->assertSee('₹1,37,900.00');
        $this->get('/my/annual-review?type=year&year=2026')->assertOk()->assertSee('Calendar year');
    }

    public function test_an_export_is_built_in_the_background_and_kept_24_hours(): void
    {
        ['user' => $user] = $this->activity();
        Queue::fake();
        $before = [$this->transactionCount($user), DB::table('accounts')->where('user_id', $user->id)->sum('current_balance')];

        $this->actingAs($user)->post('/my/exports', ['report' => 'smart_report_summary', 'format' => 'csv', 'period' => 'month', 'at' => '2026-06-01', 'group' => 'category', 'user_id' => 'someone-else', 'note' => 'ignored'])
            ->assertRedirect('/my/exports');
        $export = Export::query()->where('user_id', $user->id)->sole();
        $this->assertSame(['queued', ['period' => 'month', 'at' => '2026-06-01', 'group' => 'category']], [$export->status, $export->parameters], 'Only the period and grouping are stored.');
        Queue::assertPushed(GenerateExport::class, fn ($job) => $job->exportId === $export->id);

        app(Exporter::class)->generate($export->id);
        app(Exporter::class)->generate($export->id); // a retry or a second worker changes nothing
        $export->refresh();
        $this->assertSame('ready', $export->status);
        $this->assertSame($export->ready_at->copy()->addHours(24)->toDateTimeString(), $export->expires_at->toDateTimeString());
        Storage::disk(Exporter::DISK)->assertExists($export->storage_path);
        $this->assertStringContainsString('Fixture Food', Storage::disk(Exporter::DISK)->get($export->storage_path));
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $user->id)->where('type', 'export_ready')->count());
        $log = DB::table('activity_logs')->where('user_id', $user->id)->where('event_type', 'report_exported')->sole();
        $this->assertSame(['smart_report_summary.csv', 1], [$log->safe_reference, (int) $log->is_admin_visible]);
        $this->assertStringNotContainsString('Fixture', (string) $log->description.(string) $log->changes, 'The log holds no names or figures.');
        $this->assertSame($before, [$this->transactionCount($user), DB::table('accounts')->where('user_id', $user->id)->sum('current_balance')], 'Exports change nothing.');

        $this->get('/my/exports/'.$export->id.'/download')->assertOk()->assertHeader('content-disposition');
        $this->assertNotNull($export->refresh()->downloaded_at);

        foreach ($this->others() as $type => $other) {
            $this->flushSession();
            $this->actingAs($other)->get('/my/exports/'.$export->id.'/download')->assertNotFound();
            $this->get('/my/exports')->assertOk()->assertDontSee('Smart report — summary');
        }

        $this->travel(25)->hours();
        $this->flushSession();
        $this->actingAs($user)->get('/my/exports/'.$export->id.'/download')->assertRedirect('/my/exports');
        $this->assertSame(1, app(Exporter::class)->expire());
        $this->assertSame(0, app(Exporter::class)->expire(), 'Idempotent.');
        Storage::disk(Exporter::DISK)->assertMissing((string) $export->getOriginal('storage_path'));
        $this->assertSame('expired', $export->refresh()->status);
    }

    public function test_excel_and_pdf_files_are_written(): void
    {
        ['user' => $user] = $this->activity();
        Queue::fake();
        foreach (['xlsx' => 'PK', 'pdf' => '%PDF'] as $format => $magic) {
            foreach (['expense_analytics', 'month_comparison', 'annual_review', 'smart_report_statement'] as $report) {
                $this->actingAs($user)->post('/my/exports', ['report' => $report, 'format' => $format, 'period' => 'fy', 'at' => '2026-06-01', 'month' => '2026-06', 'type' => 'fy', 'year' => '2026']);
                $export = Export::query()->where('user_id', $user->id)->where('report_type', $report)->where('format', $format)->sole();
                app(Exporter::class)->generate($export->id);
                $this->assertSame('ready', $export->refresh()->status, "{$report}.{$format}");
                $this->assertStringStartsWith($magic, Storage::disk(Exporter::DISK)->get($export->storage_path));
            }
        }
    }

    public function test_exporting_needs_the_export_key_and_permanent_deletion_discards_files(): void
    {
        ['user' => $user, 'savings' => $savings] = $this->activity();
        Queue::fake();
        $this->actingAs($user)->post('/my/exports', ['report' => 'expense_analytics', 'format' => 'csv', 'period' => 'month']);
        $export = Export::query()->where('user_id', $user->id)->sole();
        app(Exporter::class)->generate($export->id);

        // Permanently deleting any record deletes every unexpired export file of the user (Schema, `exports`).
        $t = $this->record($user, 'expense', '5.00', $savings, null, '2026-06-10T10:00');
        $this->delete('/my/transactions/'.$t->reference);
        $this->delete('/my/transactions/'.$t->reference.'/permanent');
        $this->assertSame(['expired', null], [$export->refresh()->status, $export->storage_path]);
        $this->assertNotNull($export->file_deleted_at);

        $role = Role::query()->create(['name' => 'Fixture no exports', 'slug' => 'fixture-no-exports', 'user_type' => 'regular', 'is_system' => false]);
        foreach (DB::table('permissions')->where('scope', 'own')->where('key', 'not like', '%.export')->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $user->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();
        $this->actingAs($user->refresh())->post('/my/exports', ['report' => 'expense_analytics', 'format' => 'csv'])->assertForbidden();
        $this->get('/my/analytics')->assertOk()->assertDontSee('name="format"', false);
        $this->assertSame(1, Export::query()->where('user_id', $user->id)->count());
    }

    public function test_nobody_else_sees_these_reports(): void
    {
        ['user' => $owner] = $this->activity();
        foreach ($this->others() as $type => $other) {
            $this->flushSession();
            $this->actingAs($other);
            foreach (['/my/reports?period=fy&at=2026-06-01', '/my/reports?kind=statement&period=fy&at=2026-06-01', '/my/analytics?period=fy&at=2026-06-01',
                '/my/month-comparison?month=2026-06', '/my/annual-review?type=fy&year=2026'] as $url) {
                $response = $this->get($url);
                $this->assertContains($response->getStatusCode(), [200, 403], "{$type} {$url}");
                $response->assertDontSee('Fixture Food')->assertDontSee('85,000')->assertDontSee('Fixture Grocer');
            }
        }
        $this->assertInstanceOf(User::class, $owner);
    }

    public function test_an_account_kept_out_of_net_worth_is_also_out_of_the_review(): void
    {
        $user = $this->makeUser();
        $this->bankAccount($user, '1000.00', '2026-03-01');
        app(AccountManager::class)->create($user, ['account_type' => 'cash', 'name' => 'Fixture Hidden', 'opening_balance' => '500', 'opening_balance_date' => '2026-03-01', 'include_in_net_worth' => false]);
        $at = app(NetWorth::class)->at($user, '2026-04-30');
        $this->assertSame(['1000.00', ['Fixture Hidden']], [$at['net_worth'], array_column($at['excluded'], 'name')]);
    }
}
