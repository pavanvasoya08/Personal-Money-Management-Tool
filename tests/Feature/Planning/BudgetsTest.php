<?php

namespace Tests\Feature\Planning;

use App\Models\Budget;
use App\Models\Category;
use App\Models\User;
use App\Notifications\Planning\PlanningEmail;
use App\Services\Planning\BudgetAlerts;
use App\Services\Planning\BudgetFigures;
use App\Services\Planning\BudgetHistory;
use App\Services\Planning\BudgetManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 8 budgets (MRD Part 13; Financial Calculation Rules T-31, T-32, T-62; D-12). Fictional fixtures only.
 * Spending is completed expense rows in the period (split rows by part) minus refunds; pending entries and
 * transfers never count.
 */
class BudgetsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        // 15 May 2026, 11:30 in Asia/Kolkata: May 2026 is the current month.
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
        Notification::fake();
    }

    private function budget(User $owner, array $lines, ?string $total = null, ?int $alert = null, string $type = 'monthly', string $start = '2026-05-01', bool $repeats = true): Budget
    {
        return app(BudgetManager::class)->create($owner, [
            'name' => 'Fixture Budget', 'period_type' => $type, 'start_date' => $start, 'repeats' => $repeats, 'total_limit' => $total,
            'alert_threshold_percent' => $alert, 'lines' => array_map(fn ($l) => ['category_id' => $l[0]->id, 'limit_amount' => $l[1]], $lines),
        ]);
    }

    private function figures(Budget $budget): array
    {
        $f = app(BudgetFigures::class);

        return $f->figures($budget, $f->periodFor($budget)['period']);
    }

    public function test_t31_spent_remaining_and_progress_with_splits_refunds_pending_and_transfers(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100000.00');
        $wallet = $this->cash($user, '0.00');
        $groceries = $this->category($user, 'expense', 'Fixture Groceries');
        $household = $this->category($user, 'expense', 'Fixture Household');
        $budget = $this->budget($user, [[$groceries, '12000']]);

        $this->record($user, 'expense', '8000.00', $a, $groceries, '2026-05-03T10:00');
        $this->recordSplit($user, 'expense', '3000.00', $a, [[$groceries, '2500.00'], [$household, '500.00']], '2026-05-05T10:00');
        $returned = $this->record($user, 'expense', '1000.00', $a, $groceries, '2026-05-06T10:00');
        $this->refund($user, $returned, '500.00', when: '2026-05-07T10:00');
        // Never counted: pending, a transfer, last month, another category.
        $this->record($user, 'expense', '900.00', $a, $groceries, '2026-05-08T10:00', 'pending');
        $this->record($user, 'transfer', '700.00', [$a, $wallet], when: '2026-05-08T11:00');
        $this->record($user, 'expense', '4000.00', $a, $groceries, '2026-04-30T22:00');
        $this->record($user, 'expense', '4000.00', $a, $household, '2026-05-09T10:00');

        $f = $this->figures($budget);
        // 8,000 + 2,500 + 1,000 − 500 = 11,000 … minus nothing else.
        $this->assertSame('11000.00', $f['spent']);
        $this->assertSame('12000.00', $f['limit']);
        $this->assertSame('1000.00', $f['remaining']);
        $this->assertSame('91.7', $f['progress']);
        $this->assertCount(1, $f['lines']);

        // T-31 exactly: 10,000 of 12,000 is 83.3%.
        $this->assertSame(['progress' => '83.3', 'remaining' => '2000.00'], array_intersect_key(BudgetFigures::measure('12000.00', '10000.00'), ['progress' => 1, 'remaining' => 1]));
    }

    public function test_overspending_shows_a_negative_remainder_and_t32_budgets_are_never_summed(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $travel = $this->category($user, 'expense', 'Fixture Travel');
        $one = $this->budget($user, [[$food, '5000']]);
        $two = $this->budget($user, [[$food, '8000'], [$travel, '2000']]);
        $this->record($user, 'expense', '6000.00', $a, $food, '2026-05-04T10:00');

        $this->assertSame('-1000.00', $this->figures($one)['remaining']);
        $this->assertTrue($this->figures($one)['over']);
        $this->assertSame('120.0', $this->figures($one)['progress']);
        // The same spending appears in each budget; nothing adds the two remainders together.
        $this->assertSame('6000.00', $this->figures($two)['spent']);
        $this->assertSame('10000.00', $this->figures($two)['limit']);

        $this->actingAs($user)->get('/my/budgets')->assertOk()->assertSee($one->reference)->assertSee($two->reference)->assertSee('over the limit');
        $this->actingAs($user)->get('/my/budgets/'.$one->reference)->assertOk()->assertSee('Fixture Food')->assertSee('May 2026');
    }

    public function test_a_main_category_line_includes_its_subcategories_and_a_total_only_budget_counts_all_spending(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $snacks = Category::newForOwner($user, ['name' => 'Fixture Snacks', 'kind' => 'expense', 'parent_id' => $food->id]);
        $snacks->save();
        $rent = $this->category($user, 'expense', 'Fixture Rent');
        $this->record($user, 'expense', '1200.00', $a, $food, '2026-05-02T10:00');
        $this->record($user, 'expense', '300.00', $a, $snacks, '2026-05-02T11:00');
        $this->record($user, 'expense', '15000.00', $a, $rent, '2026-05-02T12:00');

        $this->assertSame('1500.00', $this->figures($this->budget($user, [[$food, '2000']]))['spent']);
        $this->assertSame('16500.00', $this->figures($this->budget($user, [], total: '20000'))['spent']);

        // A subcategory cannot sit beside its own main category in one budget.
        $this->expectException(\App\Services\Finance\FinanceRuleViolation::class);
        $this->budget($user, [[$food, '2000'], [$snacks, '500']]);
    }

    public function test_the_form_validates_and_creates_a_budget_with_lines(): void
    {
        $user = $this->makeUser();
        $food = $this->category($user, 'expense', 'Fixture Food');
        $salary = $this->category($user, 'income', 'Fixture Salary');
        $base = ['name' => 'Fixture Monthly', 'period_type' => 'monthly', 'start_date' => '2026-05-20', 'repeats' => '1', 'alert_threshold_percent' => '80'];

        $this->actingAs($user)->post('/my/budgets', $base)->assertSessionHasErrors('lines');
        $this->actingAs($user)->post('/my/budgets', $base + ['lines' => [['category_id' => $salary->id, 'limit_amount' => '100']]])->assertSessionHasErrors('lines.0.category_id');
        $this->actingAs($user)->post('/my/budgets', $base + ['lines' => [['category_id' => $food->id, 'limit_amount' => '0']]])->assertSessionHasErrors('lines.0.limit_amount');
        $this->actingAs($user)->post('/my/budgets', ['period_type' => 'custom', 'start_date' => '2026-05-10', 'end_date' => '2026-05-01', 'total_limit' => '100'] + $base)->assertSessionHasErrors('end_date');
        $this->assertSame(0, Budget::query()->ownedBy($user)->count());

        $this->actingAs($user)->post('/my/budgets', $base + ['lines' => [['category_id' => $food->id, 'limit_amount' => '12,000.00'], ['category_id' => '', 'limit_amount' => '']]])
            ->assertRedirect('/my/budgets/BDG-000001');
        $budget = Budget::query()->ownedBy($user)->sole();
        // The first period is normalised to the whole month containing the start date.
        $this->assertSame(['2026-05-01', '2026-05-31'], [$budget->start_date->format('Y-m-d'), $budget->end_date->format('Y-m-d')]);
        $this->assertSame(1, DB::table('budget_lines')->where('budget_id', $budget->id)->count());
        $this->assertSame(0, DB::table('activity_logs')->where('module', 'budgets')->where('changes', 'like', '%12000%')->count(), 'History never stores amounts.');
    }

    public function test_t62_the_alert_fires_once_per_period_and_the_email_follows_the_preference(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $budget = $this->budget($user, [[$food, '10000']], alert: 80);

        $this->record($user, 'expense', '7000.00', $a, $food, '2026-05-03T10:00');
        $this->assertSame(0, DB::table('notifications')->where('type', BudgetAlerts::TYPE)->count(), '70% is below the threshold.');

        $this->record($user, 'expense', '1000.00', $a, $food, '2026-05-04T10:00');
        $this->record($user, 'expense', '1500.00', $a, $food, '2026-05-05T10:00');
        $this->assertSame(1, DB::table('notifications')->where('type', BudgetAlerts::TYPE)->where('notifiable_id', $user->id)->count(), 'Once per period.');
        Notification::assertSentToTimes($user, PlanningEmail::class, 1);
        $data = json_decode((string) DB::table('notifications')->where('type', BudgetAlerts::TYPE)->value('data'), true);
        $this->assertSame([$budget->id, '2026-05-01'], [$data['budget_id'], $data['period_start']]);
        $this->assertStringNotContainsString('8000', $data['message'], 'The message names the percentage, not amounts.');

        $this->actingAs($user)->get('/notifications')->assertOk()->assertSee('Budget alert: Fixture Budget');

        // Next month a new alert can fire; with the email preference off only the dashboard notice is sent.
        DB::table('user_settings')->where('user_id', $user->id)->update(['email_budget_alerts' => 0]);
        $this->travelTo(new \DateTimeImmutable('2026-06-10 06:00:00', new \DateTimeZone('UTC')));
        $this->record($user, 'expense', '9000.00', $a, $food, '2026-06-02T10:00');
        $this->assertSame(2, DB::table('notifications')->where('type', BudgetAlerts::TYPE)->count());
        Notification::assertSentToTimes($user, PlanningEmail::class, 1);
    }

    public function test_ended_periods_are_kept_as_history(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $budget = $this->budget($user, [[$food, '5000']], start: '2026-04-01');
        $this->record($user, 'expense', '4200.00', $a, $food, '2026-04-12T10:00');

        $this->assertSame(1, app(BudgetHistory::class)->record($user), 'April has ended on 15 May.');
        $this->assertSame(0, app(BudgetHistory::class)->record($user), 'Recorded once.');
        $row = DB::table('budget_period_results')->where('budget_id', $budget->id)->sole();
        $this->assertSame(['2026-04-01', '4200.00'], [(string) $row->period_start, number_format((float) $row->spent_total, 2, '.', '')]);

        $this->actingAs($user)->get('/my/budgets/'.$budget->reference)->assertOk()->assertSee('April 2026');
        $this->actingAs($user)->get('/my/budgets/'.$budget->reference.'?period=2026-04-10')->assertOk()->assertSee('₹4,200.00');
    }

    public function test_budgets_go_to_the_recycle_bin_with_their_lines(): void
    {
        $user = $this->makeUser();
        $food = $this->category($user, 'expense', 'Fixture Food');
        $budget = $this->budget($user, [[$food, '5000']]);

        $this->actingAs($user)->delete('/my/budgets/'.$budget->reference)->assertRedirect();
        $this->assertSoftDeleted('budgets', ['id' => $budget->id]);
        $this->assertSame(0, DB::table('budget_lines')->where('budget_id', $budget->id)->whereNull('deleted_at')->count());
        $this->actingAs($user)->post('/my/budgets/'.$budget->reference.'/restore')->assertRedirect();
        $this->assertNotSoftDeleted('budgets', ['id' => $budget->id]);
        $this->assertSame(1, DB::table('budget_lines')->where('budget_id', $budget->id)->whereNull('deleted_at')->count());
    }

    public function test_nobody_else_can_open_or_change_a_budget(): void
    {
        $owner = $this->makeUser();
        $food = $this->category($owner, 'expense', 'Fixture Food');
        $budget = $this->budget($owner, [[$food, '5000']]);

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $type === 'super_admin' ? (User::query()->where('user_type', 'super_admin')->first() ?? $this->makeUser($type)) : $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other);
            foreach ([['get', ''], ['get', '/edit'], ['put', ''], ['delete', ''], ['post', '/restore']] as [$method, $suffix]) {
                $this->{$method}('/my/budgets/'.$budget->reference.$suffix, ['name' => 'Hijack', 'period_type' => 'monthly', 'start_date' => '2026-05-01', 'total_limit' => '1'])->assertNotFound();
            }
            $this->get('/my/budgets')->assertOk()->assertDontSee($budget->reference);
            // The owner's notifications are not theirs either.
            $this->get('/notifications')->assertOk()->assertDontSee('Fixture Budget');
        }
        $this->assertNotSoftDeleted('budgets', ['id' => $budget->id]);
        $this->assertSame('Fixture Budget', $budget->refresh()->name);
    }
}
