<?php

namespace Tests\Feature\Snapshots;

use App\Models\Export;
use App\Models\FinancialSnapshot;
use App\Models\Role;
use App\Models\WhatIfScenario;
use App\Services\Authorization\PermissionService;
use App\Services\Exports\Exporter;
use App\Services\Finance\AccountManager;
use App\Services\Finance\TransactionManager;
use App\Services\Obligations\EmiManager;
use App\Services\Snapshots\SnapshotManager;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;
use Tests\Feature\Obligations\ObligationTestHelpers;

/**
 * Phase 12: the Financial Snapshot Dashboard (MRD Part 18; D-11, D-20; T-35, T-36, T-60) and the What If
 * simulator (MRD Part 19). Fictional fixtures only.
 */
class SnapshotsAndSimulatorTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new DateTimeImmutable('2026-06-15 06:00:00', new DateTimeZone('UTC')));
        Storage::fake(Exporter::DISK);
    }

    /** Every financial table's row count and the balances: what a snapshot view or a simulation must never change. */
    private function realState(string $userId): array
    {
        $state = [];
        foreach (['transactions', 'transaction_splits', 'obligation_payments', 'loans', 'emis', 'emi_installments', 'subscriptions', 'subscription_charges', 'recurring_rules', 'recurring_occurrences', 'budgets', 'goals', 'goal_contributions', 'notifications'] as $table) {
            $state[$table] = DB::table($table)->when($table !== 'notifications', fn ($q) => $q->where('user_id', $userId), fn ($q) => $q->where('notifiable_id', $userId))->count();
        }
        $state['balances'] = DB::table('accounts')->where('user_id', $userId)->orderBy('id')->pluck('current_balance')->all();
        $state['cards'] = DB::table('cards')->where('user_id', $userId)->orderBy('id')->pluck('current_outstanding')->all();

        return $state;
    }

    public function test_t35_a_snapshot_stays_frozen_until_recalculated(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00', '2026-01-01');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $t = $this->record($user, 'expense', '1000.00', $savings, $food, '2026-05-10T10:30');

        // Before a snapshot exists, May shows Live Data (U-1).
        $this->actingAs($user)->get('/my/snapshots')->assertOk()->assertSee('Live data — not yet frozen')->assertSee('May 2026');
        $this->post('/my/snapshots', ['month' => '2026-05'])->assertRedirect('/my/snapshots?month=2026-05');
        $snapshot = FinancialSnapshot::query()->where('user_id', $user->id)->sole();
        $this->assertSame(['SNP-000001', 1, 'user', '1000.00', '9000.00'], [$snapshot->reference, $snapshot->version, $snapshot->generated_by, (string) $snapshot->total_expense, (string) $snapshot->net_worth]);
        $this->post('/my/snapshots', ['month' => '2026-05']);
        $this->assertSame(1, FinancialSnapshot::query()->where('user_id', $user->id)->count(), 'A month gets one snapshot.');
        $this->post('/my/snapshots', ['month' => '2026-06'])->assertSessionHasErrors('month');

        app(TransactionManager::class)->update($user, $t->refresh(), ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '1500.00', 'holding' => 'account:'.$savings->id, 'category_id' => $food->id]);
        $this->assertSame('1000.00', (string) $snapshot->refresh()->total_expense, 'An edit never changes the snapshot.');
        $this->get('/my/snapshots?month=2026-05')->assertOk()->assertSee('Frozen snapshot')->assertSee('Source data has changed since this snapshot was created');

        $this->post('/my/snapshots/SNP-000001/recalculate', [])->assertSessionHasErrors('confirm');
        $this->post('/my/snapshots/SNP-000001/recalculate', ['confirm' => '1', 'reason' => 'Fixture correction'])->assertRedirect();
        $snapshot->refresh();
        $this->assertSame([2, '1500.00', '8500.00'], [$snapshot->version, (string) $snapshot->total_expense, (string) $snapshot->net_worth]);
        $revision = DB::table('snapshot_revisions')->where('snapshot_id', $snapshot->id)->sole();
        $previous = json_decode($revision->previous_figures, true);
        $this->assertSame([1, 2, '1000.00', 'Fixture correction', $user->id], [(int) $revision->from_version, (int) $revision->to_version, $previous['headline']['total_expense'], $revision->reason, $revision->recalculated_by]);
        $this->assertSame(1, DB::table('activity_logs')->where('user_id', $user->id)->where('event_type', 'snapshot.recalculated')->count());
        $this->get('/my/snapshots?month=2026-05&compare='.$revision->id)->assertOk()->assertSee('Version 1 compared with version 2')->assertDontSee('Source data has changed');
    }

    public function test_t36_a_month_without_transactions_and_the_month_end_position(): void
    {
        $user = $this->makeUser();
        $this->bankAccount($user, '25000.00', '2026-01-01');
        $snapshot = app(SnapshotManager::class)->generate($user, 2026, 4, 'user');
        $f = $snapshot->figures;

        $this->assertSame(['0.00', '0.00', '0.00', null], [$f['activity']['income'], $f['activity']['expense'], $f['activity']['savings'], $f['activity']['savings_rate']]);
        $this->assertSame(['25000.00', '25000.00'], [$f['position']['groups']['bank']['total'], (string) $snapshot->net_worth], 'Month-end balances are present.');
    }

    public function test_t60_the_scheduled_snapshot_runs_at_0200_on_the_5th_in_the_users_timezone(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '1000.00', '2026-01-01');
        $this->record($user, 'expense', '100.00', $savings, null, '2026-06-20T10:00');
        $manager = app(SnapshotManager::class);

        // 5 July 01:59 IST = 4 July 20:29 UTC: not yet. 02:01 IST: June's snapshot is made, once.
        $this->assertSame(0, $manager->runDue(new DateTimeImmutable('2026-07-04 20:29:00', new DateTimeZone('UTC')))['created']);
        $this->travelTo(new DateTimeImmutable('2026-07-04 20:31:00', new DateTimeZone('UTC')));
        $manager->runDue(new DateTimeImmutable('2026-07-04 20:31:00', new DateTimeZone('UTC')));
        $june = FinancialSnapshot::query()->where('user_id', $user->id)->where('period_year', 2026)->where('period_month', 6)->sole();
        $this->assertSame(['system', '100.00'], [$june->generated_by, (string) $june->total_expense]);
        $manager->runDue(new DateTimeImmutable('2026-07-04 21:00:00', new DateTimeZone('UTC')));
        $this->assertSame(1, FinancialSnapshot::query()->where('user_id', $user->id)->count(), 'Never a second snapshot.');

        $this->artisan('pmm:generate-snapshots')->assertSuccessful();
    }

    public function test_d20_permanent_deletion_removes_the_named_line_and_keeps_totals(): void
    {
        $user = $this->makeUser();
        $this->bankAccount($user, '1000.00', '2026-01-01');
        $spare = app(AccountManager::class)->create($user, ['account_type' => 'cash', 'name' => 'Fixture Spare Wallet', 'opening_balance' => '500', 'opening_balance_date' => '2026-01-01', 'include_in_net_worth' => true]);
        $snapshot = app(SnapshotManager::class)->generate($user, 2026, 5, 'user');
        $this->assertSame('1500.00', (string) $snapshot->net_worth);

        $this->actingAs($user)->delete('/my/accounts/'.$spare->reference);
        $this->delete('/my/accounts/'.$spare->reference.'/permanent');
        $figures = $snapshot->refresh()->figures;
        $this->assertSame([], $figures['position']['groups']['cash']['lines'], 'The line naming the account is gone…');
        $this->assertSame(['500.00', '1500.00'], [$figures['position']['groups']['cash']['total'], (string) $snapshot->net_worth], '…and the totals stay as frozen.');
        $this->assertStringNotContainsString('Fixture Spare Wallet', json_encode($figures));
        $revision = DB::table('snapshot_revisions')->where('snapshot_id', $snapshot->id)->sole();
        $this->assertSame([1, 1], [(int) $revision->from_version, (int) $revision->to_version]);
        $this->assertStringNotContainsString('Fixture Spare Wallet', (string) $revision->previous_figures, 'The revision keeps no values of the deleted record.');
    }

    public function test_snapshots_belong_to_their_owner_only(): void
    {
        $owner = $this->makeUser();
        $this->bankAccount($owner, '77777.00', '2026-01-01', name: 'Fixture Owner Bank');
        $snapshot = app(SnapshotManager::class)->generate($owner, 2026, 5, 'user');

        foreach ($this->others() as $type => $other) {
            $this->flushSession();
            $this->actingAs($other);
            $page = $this->get('/my/snapshots?month=2026-05');
            $this->assertContains($page->getStatusCode(), [200, 403], $type);
            $page->assertDontSee('77,777')->assertDontSee('Fixture Owner Bank')->assertDontSee($snapshot->reference);
            $this->assertContains($this->post('/my/snapshots/'.$snapshot->reference.'/recalculate', ['confirm' => '1'])->getStatusCode(), [403, 404], $type);
        }
        $this->assertSame(1, (int) $snapshot->refresh()->version);

        // Without snapshots.edit the owner cannot recalculate either.
        $role = Role::query()->create(['name' => 'Fixture no snapshot edit', 'slug' => 'fixture-no-snapshot-edit', 'user_type' => 'regular', 'is_system' => false]);
        foreach (DB::table('permissions')->where('scope', 'own')->where('key', '<>', 'snapshots.edit')->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $owner->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();
        $this->flushSession();
        $this->actingAs($owner->refresh())->post('/my/snapshots/'.$snapshot->reference.'/recalculate', ['confirm' => '1'])->assertForbidden();
    }

    public function test_the_simulator_never_changes_real_records(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00', '2026-01-01');
        foreach (['2026-03-05', '2026-04-05', '2026-05-05'] as $day) {
            $this->record($user, 'income', '50000.00', $savings, null, $day.'T09:00');
            $this->record($user, 'expense', '20000.00', $savings, null, $day.'T12:00');
        }
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Home Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '500000',
            'interest_rate_annual' => '9', 'tenure_months' => 60, 'first_due_date' => '2026-07-05', 'occurred_at' => '2026-06-01T10:00', 'account' => 'account:'.$savings->id,
        ]);
        $goal = $this->actingAs($user)->post('/my/goals', ['name' => 'Fixture Trip', 'target_amount' => '50000']);
        $goalRef = DB::table('goals')->where('user_id', $user->id)->value('reference');
        $before = $this->realState($user->id);

        // Scenario L: +₹25,000 income and −₹10,000 expenses a month, plus a prepayment and a goal top-up.
        $this->post('/my/simulator', ['name' => 'Fixture raise', 'months' => '24', 'income_extra' => '25000', 'expense_extra' => '-10000',
            'prepay_emi' => $emi->reference, 'prepay_amount' => '100000', 'prepay_month' => '3', 'prepay_mode' => 'keep_emi', 'goal' => $goalRef, 'goal_extra' => '2000'])->assertRedirect();
        $scenario = WhatIfScenario::query()->where('user_id', $user->id)->sole();
        $first = $scenario->results['scenario']['months'][0];
        $this->assertSame(['50000.00', '20000.00'], [$scenario->baseline['income'], $scenario->baseline['expense']], 'The baseline is the 3-month average.');
        $this->assertSame(['75000.00', '10000.00'], [$first['income'], $first['expense']]);
        $this->assertSame($before, $this->realState($user->id), 'Nothing real changed.');

        $this->get('/my/simulator/'.$scenario->id)->assertOk()->assertSee('Hypothetical')->assertSee('Fixture Home Loan');
        $this->post('/my/simulator/'.$scenario->id.'/run')->assertRedirect();
        $this->get('/my/dashboard')->assertOk();
        $this->assertSame($before, $this->realState($user->id), 'Running again and opening the dashboard change nothing real.');

        $this->delete('/my/simulator/'.$scenario->id)->assertRedirect();
        $this->assertSoftDeleted('what_if_scenarios', ['id' => $scenario->id]);
        $this->post('/my/simulator/'.$scenario->id.'/restore')->assertRedirect();
        $this->delete('/my/simulator/'.$scenario->id);
        $this->delete('/my/simulator/'.$scenario->id.'/permanent')->assertRedirect();
        $this->assertDatabaseMissing('what_if_scenarios', ['id' => $scenario->id]);
        $this->assertSame($before, $this->realState($user->id));
    }

    public function test_scenarios_are_private_and_cannot_name_someone_elses_records(): void
    {
        $owner = $this->makeUser();
        $this->bankAccount($owner, '1000.00', '2026-01-01');
        $this->actingAs($owner)->post('/my/simulator', ['name' => 'Fixture Private Plan', 'months' => '12']);
        $scenario = WhatIfScenario::query()->where('user_id', $owner->id)->sole();

        $other = $this->makeUser();
        $otherAccount = $this->bankAccount($other, '1000.00', '2026-01-01');
        $otherEmi = app(EmiManager::class)->create($other, [
            'name' => 'Fixture Other Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '100000',
            'interest_rate_annual' => '9', 'tenure_months' => 12, 'first_due_date' => '2026-07-05', 'occurred_at' => '2026-06-01T10:00', 'account' => 'account:'.$otherAccount->id,
        ]);
        // The owner has no EMI plan of that reference: refused, not projected.
        $this->post('/my/simulator', ['name' => 'Fixture Sneaky', 'months' => '12', 'prepay_emi' => $otherEmi->reference, 'prepay_amount' => '1000'])->assertSessionHasErrors('prepay_emi');

        foreach ($this->others() as $type => $user) {
            $this->flushSession();
            $this->actingAs($user);
            $this->assertContains($this->get('/my/simulator/'.$scenario->id)->getStatusCode(), [403, 404], $type);
            $this->get('/my/simulator')->assertDontSee('Fixture Private Plan');
            $this->assertContains($this->delete('/my/simulator/'.$scenario->id)->getStatusCode(), [403, 404], $type);
        }
        $this->assertNotSoftDeleted('what_if_scenarios', ['id' => $scenario->id]);
    }

    public function test_snapshot_and_scenario_exports(): void
    {
        $user = $this->makeUser();
        $this->bankAccount($user, '1000.00', '2026-01-01', name: 'Fixture Export Bank');
        app(SnapshotManager::class)->generate($user, 2026, 5, 'user');
        $this->actingAs($user)->post('/my/simulator', ['name' => 'Fixture Export Plan', 'months' => '12']);
        $scenario = WhatIfScenario::query()->where('user_id', $user->id)->sole();
        Queue::fake();

        $this->post('/my/exports', ['report' => 'financial_snapshot', 'format' => 'csv', 'month' => '2026-05']);
        $this->post('/my/exports', ['report' => 'what_if_scenario', 'format' => 'csv', 'scenario' => $scenario->id]);
        foreach (Export::query()->where('user_id', $user->id)->get() as $export) {
            app(Exporter::class)->generate($export->id);
            $this->assertSame('ready', $export->refresh()->status);
        }
        $files = Export::query()->where('user_id', $user->id)->pluck('storage_path')->map(fn ($p) => Storage::disk(Exporter::DISK)->get($p))->join("\n");
        $this->assertStringContainsString('Fixture Export Bank', $files);
        $this->assertStringContainsString('Hypothetical projection', $files);

        // Another user's scenario id is never found for this user.
        $other = $this->makeUser();
        $this->flushSession();
        $this->actingAs($other)->post('/my/exports', ['report' => 'what_if_scenario', 'format' => 'csv', 'scenario' => $scenario->id]);
        $export = Export::query()->where('user_id', $other->id)->sole();
        $this->expectException(ModelNotFoundException::class);
        app(Exporter::class)->generate($export->id);
    }
}
