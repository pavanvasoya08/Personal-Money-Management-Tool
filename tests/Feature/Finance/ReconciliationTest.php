<?php

namespace Tests\Feature\Finance;

use App\Jobs\DeleteUserAccount;
use App\Models\Reconciliation;
use App\Models\Role;
use App\Models\Transaction;
use App\Services\Authorization\PermissionService;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\ReconciliationManager;
use App\Services\Finance\TransactionManager;
use App\Services\Logging\AuditLogger;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/** Account reconciliation (MRD Part 15; Financial Calculation Rules T-41). Fictional fixtures only. */
class ReconciliationTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_t41_it_completes_only_when_the_difference_is_zero(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '50000.00', '2026-04-01');
        $salary = $this->record($user, 'income', '80000.00', $a, when: '2026-04-30T09:00');
        $rent = $this->record($user, 'expense', '25000.00', $a, when: '2026-05-02T09:00');
        $late = $this->record($user, 'expense', '10.00', $a, when: '2026-06-01T09:00');

        $this->actingAs($user)->post('/my/reconciliations', ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '1,04,950.00'])
            ->assertRedirect();
        $r = Reconciliation::query()->ownedBy($user)->sole();
        $this->assertSame('in_progress', $r->status);

        // Entries after the statement date are not offered.
        $this->actingAs($user)->get('/my/reconciliations/'.$r->id)->assertOk()->assertSee($salary->reference)->assertSee($rent->reference)->assertDontSee($late->reference);

        // 50,000 + 80,000 − 25,000 = 1,05,000 against 1,04,950: difference −50, cannot complete.
        $tick = ['statement_date' => '2026-05-31', 'statement_closing_balance' => '104950.00', 'cleared' => [$salary->id, $rent->id], 'action' => 'complete'];
        $this->actingAs($user)->put('/my/reconciliations/'.$r->id, $tick)->assertSessionHasErrors('cleared');
        $r->refresh();
        $this->assertSame('in_progress', $r->status);
        $this->assertSame('105000.00', (string) $r->cleared_balance, 'The ticks are saved even when completing is refused.');
        $this->assertSame('-50.00', (string) $r->difference);

        $this->actingAs($user)->put('/my/reconciliations/'.$r->id, ['statement_closing_balance' => '105000'] + $tick)->assertRedirect('/my/reconciliations/'.$r->id);
        $r->refresh();
        $this->assertSame('completed', $r->status);
        $this->assertSame('0.00', (string) $r->difference);
        $this->assertNotNull($r->completed_at);

        // The next one starts from this statement balance and no longer offers the cleared entries.
        $next = app(ReconciliationManager::class)->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-06-30', 'statement_closing_balance' => '104990.00']);
        $this->assertSame('105000.00', app(ReconciliationManager::class)->startingBalance($next));
        $this->assertSame([$late->id], app(ReconciliationManager::class)->entries($next)->pluck('id')->all());

        // A transaction ticked in a completed reconciliation stays put; the edit form warns about changes.
        $this->actingAs($user)->delete('/my/transactions/'.$rent->reference)->assertSessionHasErrors();
        $this->actingAs($user)->get('/my/transactions/'.$rent->reference.'/edit')->assertOk()->assertSee('completed reconciliation');
        $this->actingAs($user)->get('/my/transactions/'.$rent->reference)->assertOk()->assertSee('Reconciled');

        // A completed reconciliation is a record: it cannot be changed or deleted.
        $this->actingAs($user)->delete('/my/reconciliations/'.$r->id)->assertSessionHasErrors();
        $this->actingAs($user)->put('/my/reconciliations/'.$r->id, $tick)->assertSessionHasErrors();
        $this->assertNotSoftDeleted('reconciliations', ['id' => $r->id]);
    }

    public function test_statement_dates_move_forward_and_one_is_in_progress_at_a_time(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00', '2026-04-01');
        $manager = app(ReconciliationManager::class);

        foreach (['2026-03-31', 'not-a-date'] as $bad) {
            $this->actingAs($user)->post('/my/reconciliations', ['holding' => 'account:'.$a->id, 'statement_date' => $bad, 'statement_closing_balance' => '1000'])
                ->assertSessionHasErrors('statement_date');
        }
        $first = $manager->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-04-30', 'statement_closing_balance' => '1000.00']);
        $this->actingAs($user)->post('/my/reconciliations', ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '1000'])
            ->assertSessionHasErrors('holding');

        $manager->complete($user, $first);
        $this->expectException(FinanceRuleViolation::class);
        $manager->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-04-30', 'statement_closing_balance' => '1000.00']);
    }

    public function test_a_credit_card_is_reconciled_on_what_is_owed(): void
    {
        $user = $this->makeUser();
        $card = $this->creditCard($user, '0.00');
        $savings = $this->bankAccount($user, '50000.00');
        $buy = $this->record($user, 'expense', '12000.00', $card, when: '2026-05-02T10:00');
        $back = $this->refund($user, $buy, '2000.00', when: '2026-05-05T10:00');
        $pay = $this->record($user, 'transfer', '15000.00', [$savings, $card], when: '2026-05-20T10:00');
        $manager = app(ReconciliationManager::class);

        // A debit card is never offered: it spends from its account.
        $debit = $this->debitCard($user, $savings);
        $this->assertNotContains('card:'.$debit->id, array_column($manager->holdingOptions($user)['Cards'], 'value'));

        $r = $manager->create($user, ['holding' => 'card:'.$card->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '-5000.00']);
        $signed = $manager->entries($r)->pluck('signed', 'id')->all();
        $this->assertSame(['12000.00', '-2000.00', '-15000.00'], [$signed[$buy->id], $signed[$back->id], $signed[$pay->id]]);

        $manager->update($user, $r, ['statement_date' => '2026-05-31', 'statement_closing_balance' => '-5000.00', 'cleared' => [$buy->id, $back->id, $pay->id]]);
        $this->assertSame('completed', $manager->complete($user, $r)->status);
        $this->assertSame('-5000.00', $this->outstandingOf($card), 'The card is in credit, matching the statement.');
    }

    public function test_deleting_an_in_progress_reconciliation_releases_its_ticks(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00');
        $t = $this->record($user, 'expense', '100.00', $a);
        $manager = app(ReconciliationManager::class);
        $r = $manager->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '900.00']);
        $manager->update($user, $r, ['statement_date' => '2026-05-31', 'statement_closing_balance' => '900.00', 'cleared' => [$t->id]]);

        $this->actingAs($user)->delete('/my/transactions/'.$t->reference)->assertSessionHasErrors();
        $this->actingAs($user)->delete('/my/reconciliations/'.$r->id)->assertRedirect();
        $this->assertSoftDeleted('reconciliations', ['id' => $r->id]);
        $this->assertSame(1, DB::table('reconciliation_items')->where('reconciliation_id', $r->id)->whereNotNull('deleted_at')->count());

        // With the ticks released the entry can move to the Recycle Bin; restoring the reconciliation then waits for it.
        app(TransactionManager::class)->delete($user, $t->refresh());
        $this->actingAs($user)->post('/my/reconciliations/'.$r->id.'/restore')->assertSessionHasErrors();
        app(TransactionManager::class)->restore($user, Transaction::onlyTrashed()->findOrFail($t->id));
        $this->actingAs($user)->post('/my/reconciliations/'.$r->id.'/restore')->assertRedirect('/my/reconciliations/'.$r->id);
        $this->assertSame('0.00', (string) $r->refresh()->difference);

        $manager->delete($user, $r);
        $this->actingAs($user)->delete('/my/reconciliations/'.$r->id.'/permanent')->assertRedirect();
        $this->assertDatabaseMissing('reconciliations', ['id' => $r->id]);
        $this->assertSame(0, DB::table('reconciliation_items')->where('reconciliation_id', $r->id)->count());
        $this->assertNotSoftDeleted('transactions', ['id' => $t->id]);
    }

    public function test_nobody_else_can_open_or_use_a_reconciliation(): void
    {
        $owner = $this->makeUser();
        $a = $this->bankAccount($owner, '1000.00');
        $t = $this->record($owner, 'expense', '100.00', $a);
        $r = app(ReconciliationManager::class)->create($owner, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '900.00']);

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            $this->actingAs($other);
            foreach ([['get', ''], ['get', '/edit'], ['put', ''], ['delete', ''], ['post', '/restore'], ['delete', '/permanent']] as [$method, $suffix]) {
                $this->{$method}('/my/reconciliations/'.$r->id.$suffix, ['statement_date' => '2026-05-31', 'statement_closing_balance' => '0', 'cleared' => [$t->id]])->assertNotFound();
            }
            $this->get('/my/reconciliations')->assertOk()->assertDontSee($r->id);
            $this->post('/my/reconciliations', ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '0'])->assertSessionHasErrors('holding');
        }

        // The owner cannot tick another user's transaction either.
        $intruder = $this->makeUser();
        $theirs = $this->record($intruder, 'expense', '100.00', $this->bankAccount($intruder));
        $this->actingAs($owner)->put('/my/reconciliations/'.$r->id, ['statement_date' => '2026-05-31', 'statement_closing_balance' => '900', 'cleared' => [$theirs->id]])
            ->assertSessionHasErrors('cleared');
        $this->assertSame(0, DB::table('reconciliation_items')->where('reconciliation_id', $r->id)->count());
    }

    public function test_a_user_without_the_reconciliation_keys_is_refused(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00');
        $r = app(ReconciliationManager::class)->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '1000.00']);

        // A custom role with every own key except the reconciliation ones (Regular Users only).
        $role = Role::query()->create(['name' => 'Fixture no reconciliation', 'slug' => 'fixture-no-rec', 'user_type' => 'regular', 'is_system' => false]);
        foreach (DB::table('permissions')->where('scope', 'own')->where('key', 'not like', 'reconciliation.%')->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $user->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();

        $this->actingAs($user->refresh())->get('/my/reconciliations')->assertForbidden();
        $this->actingAs($user)->get('/my/reconciliations/create')->assertForbidden();
        $this->actingAs($user)->get('/my/reconciliations/'.$r->id)->assertForbidden();
        $this->actingAs($user)->get('/my/transactions')->assertOk()->assertDontSee(route('workspace.reconciliations.index'));
    }

    public function test_deleting_the_account_removes_phase_7_records(): void
    {
        $user = $this->makeUser();
        $super = $this->makeUser('super_admin');
        $a = $this->bankAccount($user, '10000.00');
        $g = $this->category($user, 'expense', 'Fixture Groceries');
        $h = $this->category($user, 'expense', 'Fixture Household');
        $t = $this->recordSplit($user, 'expense', '600.00', $a, [[$g, '400.00'], [$h, '200.00']]);
        $this->refund($user, $t, '100.00');
        $r = app(ReconciliationManager::class)->create($user, ['holding' => 'account:'.$a->id, 'statement_date' => '2026-05-31', 'statement_closing_balance' => '9400.00']);
        app(ReconciliationManager::class)->update($user, $r, ['statement_date' => '2026-05-31', 'statement_closing_balance' => '9400.00', 'cleared' => [$t->id]]);

        (new DeleteUserAccount($user->id, $super->id))->handle(app(AuditLogger::class));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        foreach (['transactions', 'transaction_splits', 'reconciliations', 'reconciliation_items', 'accounts', 'categories'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $user->id)->count(), $table);
        }
        // Correction history is kept for its retention period, without values.
        $this->assertSame(0, DB::table('transaction_corrections')->where('user_id', $user->id)->whereNotNull('new_values')->count());
    }
}
