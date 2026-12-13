<?php

namespace Tests\Feature\Planning;

use App\Enums\TransactionType;
use App\Models\Goal;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\Planning\PlanningEmail;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\PeriodTotals;
use App\Services\Planning\GoalManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 8 financial goals (MRD Part 14; Financial Calculation Rules T-33, T-67). A contribution only sets money
 * aside: it is never income or expense. Moving money is a transfer. Fictional fixtures only.
 */
class GoalsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
        Notification::fake();
    }

    private function goal(User $owner, string $target = '100000', ?string $date = '2027-04-15', ?string $account = null): Goal
    {
        return app(GoalManager::class)->create($owner, ['name' => 'Fixture Goal', 'target_amount' => $target, 'target_date' => $date, 'linked_account_id' => $account]);
    }

    private function add(User $owner, Goal $goal, string $amount, string $direction = 'contribution', array $extra = []): void
    {
        app(GoalManager::class)->contribute($owner, $goal->refresh(), ['direction' => $direction, 'amount' => $amount, 'occurred_at' => '2026-05-15T10:00'] + $extra);
    }

    public function test_t33_remaining_and_the_amount_needed_each_month(): void
    {
        $user = $this->makeUser();
        $goal = $this->goal($user);
        $this->add($user, $goal, '50000');
        $this->add($user, $goal, '5000', 'withdrawal');

        $f = app(GoalManager::class)->figures($goal->refresh());
        $this->assertSame('45000.00', $f['saved']);
        $this->assertSame('55000.00', $f['remaining']);
        $this->assertSame('45.0', $f['progress']);
        $this->assertSame(11, $f['months_left'], '15 May 2026 to 15 April 2027.');
        $this->assertSame('5000.00', $f['per_month']);
        $this->assertSame('active', $goal->status);

        // Contributions never touch income, expense or balances.
        $totals = app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31');
        $this->assertSame(['0.00', '0.00'], [$totals['income'], $totals['expense']]);
        $this->assertSame(0, Transaction::query()->ownedBy($user)->count());
    }

    public function test_a_withdrawal_cannot_exceed_what_is_saved(): void
    {
        $user = $this->makeUser();
        $goal = $this->goal($user);
        $this->add($user, $goal, '1000');

        $this->actingAs($user)->post('/my/goals/'.$goal->reference.'/entries', ['direction' => 'withdrawal', 'amount' => '1,000.01', 'occurred_at' => '2026-05-15T10:00'])
            ->assertSessionHasErrors('amount');
        $this->assertSame('1000.00', (string) $goal->refresh()->saved_amount);
    }

    public function test_t67_reaching_the_target_notifies_once_and_the_email_follows_the_preference(): void
    {
        $user = $this->makeUser();
        $goal = $this->goal($user, '10000');
        $this->add($user, $goal, '6000');
        $this->add($user, $goal, '4000');

        $this->assertSame('achieved', $goal->refresh()->status);
        $this->assertSame(1, DB::table('notifications')->where('type', GoalManager::TYPE)->where('notifiable_id', $user->id)->count());
        Notification::assertSentToTimes($user, PlanningEmail::class, 1);

        // More money does not notify again; dropping below the target makes it active again.
        $this->add($user, $goal, '500');
        $this->add($user, $goal, '2000', 'withdrawal');
        $this->assertSame('active', $goal->refresh()->status);
        $this->assertSame(1, DB::table('notifications')->where('type', GoalManager::TYPE)->count());

        // Reaching it again notifies again, but with the email turned off only on the dashboard.
        DB::table('user_settings')->where('user_id', $user->id)->update(['email_goal_achieved' => 0]);
        $this->add($user, $goal, '1500');
        $this->assertSame(2, DB::table('notifications')->where('type', GoalManager::TYPE)->count());
        Notification::assertSentToTimes($user, PlanningEmail::class, 1);
    }

    public function test_moving_money_records_a_transfer_to_the_linked_account(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '20000.00', name: 'Fixture Goal Savings');
        $main = $this->bankAccount($user, '50000.00', name: 'Fixture Main');
        $goal = $this->goal($user, '30000', account: $savings->id);

        $this->actingAs($user)->post('/my/goals/'.$goal->reference.'/entries', [
            'direction' => 'contribution', 'amount' => '5,000', 'occurred_at' => '2026-05-15T10:00', 'move_money' => '1', 'account' => 'account:'.$main->id,
        ])->assertRedirect('/my/goals/'.$goal->reference);

        $this->assertSame('5000.00', (string) $goal->refresh()->saved_amount);
        $this->assertSame('25000.00', $this->balanceOf($savings));
        $this->assertSame('45000.00', $this->balanceOf($main));
        $transfer = Transaction::query()->ownedBy($user)->sole();
        $this->assertSame(TransactionType::Transfer, $transfer->type);
        $this->assertSame($transfer->id, DB::table('goal_contributions')->where('goal_id', $goal->id)->value('transaction_id'));

        // The other account must be a different one of the user's own accounts.
        $this->actingAs($user)->post('/my/goals/'.$goal->reference.'/entries', [
            'direction' => 'contribution', 'amount' => '10', 'occurred_at' => '2026-05-15T10:00', 'move_money' => '1', 'account' => 'account:'.$savings->id,
        ])->assertSessionHasErrors('account');

        $this->actingAs($user)->get('/my/goals/'.$goal->reference)->assertOk()->assertSee($transfer->reference)->assertSee('₹5,000.00');
    }

    public function test_entries_can_be_removed_and_goals_go_to_the_recycle_bin(): void
    {
        $user = $this->makeUser();
        $goal = $this->goal($user);
        $this->add($user, $goal, '3000');
        $this->add($user, $goal, '2000', 'withdrawal');
        $first = DB::table('goal_contributions')->where('goal_id', $goal->id)->where('direction', 'contribution')->value('id');

        try {
            app(GoalManager::class)->removeContribution($user, $goal->refresh(), $first);
            $this->fail('Removing the only contribution would leave a negative amount saved.');
        } catch (FinanceRuleViolation) {
            $this->assertSame('1000.00', (string) $goal->refresh()->saved_amount);
        }

        $withdrawal = DB::table('goal_contributions')->where('goal_id', $goal->id)->where('direction', 'withdrawal')->value('id');
        $this->actingAs($user)->delete('/my/goals/'.$goal->reference.'/entries/'.$withdrawal)->assertRedirect();
        $this->assertSame('3000.00', (string) $goal->refresh()->saved_amount);

        $this->actingAs($user)->delete('/my/goals/'.$goal->reference)->assertRedirect();
        $this->assertSoftDeleted('goals', ['id' => $goal->id]);
        $this->assertSame(0, DB::table('goal_contributions')->where('goal_id', $goal->id)->whereNull('deleted_at')->count());
        $this->actingAs($user)->post('/my/goals/'.$goal->reference.'/restore')->assertRedirect();
        $this->assertNotSoftDeleted('goals', ['id' => $goal->id]);
        $this->assertSame(1, DB::table('goal_contributions')->where('goal_id', $goal->id)->whereNull('deleted_at')->count());
    }

    public function test_nobody_else_can_open_or_change_a_goal(): void
    {
        $owner = $this->makeUser();
        $goal = $this->goal($owner);
        $this->add($owner, $goal, '100');
        $entry = DB::table('goal_contributions')->where('goal_id', $goal->id)->value('id');

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $type === 'super_admin' ? (User::query()->where('user_type', 'super_admin')->first() ?? $this->makeUser($type)) : $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other);
            foreach ([['get', ''], ['get', '/edit'], ['put', ''], ['delete', ''], ['post', '/entries'], ['delete', '/entries/'.$entry]] as [$method, $suffix]) {
                $this->{$method}('/my/goals/'.$goal->reference.$suffix, ['name' => 'Hijack', 'target_amount' => '1', 'direction' => 'contribution', 'amount' => '1', 'occurred_at' => '2026-05-15T10:00'])->assertNotFound();
            }
            $this->get('/my/goals')->assertOk()->assertDontSee($goal->reference);
        }
        $this->assertSame('100.00', (string) $goal->refresh()->saved_amount);
    }
}
