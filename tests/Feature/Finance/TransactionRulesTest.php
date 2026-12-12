<?php

namespace Tests\Feature\Finance;

use App\Models\Transaction;
use App\Services\Finance\AccountManager;
use App\Services\Finance\CardManager;
use App\Services\Finance\CategoryManager;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/** Transaction entry through the screens: validation, financial rules, references and history. */
class TransactionRulesTest extends DatabaseTestCase
{
    use FinanceFixtures;

    private function form(array $overrides = []): array
    {
        return $overrides + ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '₹1,250.50', 'description' => 'Fixture spend'];
    }

    public function test_an_expense_is_saved_with_a_reference_in_utc_and_changes_the_balance(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '5000.00');
        $food = $this->category($user);

        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id, 'category_id' => $food->id]))
            ->assertRedirect('/my/transactions/TXN-000001');

        $t = Transaction::query()->ownedBy($user)->sole();
        $this->assertSame('TXN-000001', $t->reference);
        $this->assertSame('1250.50', (string) $t->amount);
        $this->assertSame('2026-05-10 05:00:00', DB::table('transactions')->where('id', $t->id)->value('occurred_at'), 'IST input stored as UTC');
        $this->assertSame('3749.50', $this->balanceOf($a));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'event_type' => 'transactions.created', 'record_reference' => 'TXN-000001', 'is_admin_visible' => 0]);

        $this->actingAs($user)->get('/my/transactions/TXN-000001')->assertOk()->assertSee('Happened on')->assertSee('Recorded on')->assertSee('₹1,250.50');
        $this->actingAs($user)->get('/my/transactions')->assertOk()->assertSee('TXN-000001');
    }

    public function test_save_and_add_another_returns_to_the_form(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id, 'category_id' => $this->category($user)->id, 'amount' => '10', 'after' => 'another']))
            ->assertRedirect(route('workspace.transactions.create', ['type' => 'expense']));
    }

    public function test_references_never_reuse_a_number(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $first = $this->record($user, 'expense', '1.00', $a);
        app(TransactionManager::class)->delete($user, $first);
        app(TransactionManager::class)->forceDelete($user, $first->refresh());
        $second = $this->record($user, 'expense', '1.00', $a);

        $this->assertSame('TXN-000001', $first->reference);
        $this->assertSame('TXN-000002', $second->reference);
    }

    public function test_amount_and_required_fields_are_validated(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user);
        $food = $this->category($user);

        foreach (['0', '-5', '12.345', 'abc', ''] as $bad) {
            $this->actingAs($user)->post('/my/transactions', $this->form(['amount' => $bad, 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('amount');
        }
        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id]))->assertSessionHasErrors('category_id');
        // A refund is recorded from the expense it refunds; without one it is refused.
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'refund', 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('refund_of');
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'obligation_out', 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('type');
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'transfer']))->assertSessionHasErrors(['from', 'to']);
        $this->assertSame(0, Transaction::query()->ownedBy($user)->count());
    }

    public function test_category_kind_must_match_and_archived_categories_are_refused(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user);
        $salary = $this->category($user, 'income', 'Fixture Salary');
        $food = $this->category($user);

        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id, 'category_id' => $salary->id]))->assertSessionHasErrors('category_id');
        app(CategoryManager::class)->setArchived($user, $food, true);
        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('category_id');
        $this->assertSame(0, Transaction::query()->ownedBy($user)->count());
    }

    public function test_income_goes_into_an_account_and_transfers_need_two_different_places(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $card = $this->creditCard($user);
        $debit = $this->debitCard($user, $a);
        $salary = $this->category($user, 'income', 'Fixture Salary');

        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'income', 'holding' => 'card:'.$card->id, 'category_id' => $salary->id]))->assertSessionHasErrors('holding');
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'transfer', 'from' => 'account:'.$a->id, 'to' => 'account:'.$a->id]))->assertSessionHasErrors('to');
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'transfer', 'from' => 'card:'.$card->id, 'to' => 'account:'.$a->id]))->assertSessionHasErrors('from');
        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'transfer', 'from' => 'account:'.$a->id, 'to' => 'card:'.$debit->id]))->assertSessionHasErrors('to');
        $this->assertSame(0, Transaction::query()->ownedBy($user)->count());

        $this->actingAs($user)->post('/my/transactions', $this->form(['type' => 'transfer', 'from' => 'account:'.$a->id, 'to' => 'card:'.$card->id, 'category_id' => $salary->id]))->assertRedirect();
        $this->assertNull(Transaction::query()->ownedBy($user)->sole()->category_id, 'Transfers never have a category.');
    }

    public function test_nothing_before_the_opening_date(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '0.00', '2026-05-01');
        $food = $this->category($user);

        // 30 April 23:59 local time is before the opening day; 1 May 00:00 is on it.
        $this->actingAs($user)->post('/my/transactions', $this->form(['occurred_at' => '2026-04-30T23:59', 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('occurred_at');
        $this->actingAs($user)->post('/my/transactions', $this->form(['occurred_at' => '2026-05-01T00:00', 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertRedirect();

        // Moving the opening date after an existing entry is refused.
        $this->expectException(FinanceRuleViolation::class);
        app(AccountManager::class)->update($user, $a->refresh(), ['name' => $a->name, 'opening_balance' => '0', 'opening_balance_date' => '2026-05-02', 'status' => 'active']);
    }

    public function test_closed_accounts_and_blocked_cards_take_no_new_entries_but_keep_old_ones(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $card = $this->creditCard($user);
        $food = $this->category($user);
        $old = $this->record($user, 'expense', '10.00', $a, $food);

        app(AccountManager::class)->update($user, $a, ['name' => $a->name, 'opening_balance' => '100.00', 'opening_balance_date' => '2026-04-01', 'status' => 'closed']);
        app(CardManager::class)->update($user, $card, ['name' => $card->name, 'opening_outstanding' => '0', 'opening_outstanding_date' => '2026-04-01', 'status' => 'blocked']);

        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertSessionHasErrors('holding');
        $this->actingAs($user)->post('/my/transactions', $this->form(['holding' => 'card:'.$card->id, 'category_id' => $food->id]))->assertSessionHasErrors('holding');

        // The existing entry of the closed account can still be corrected, and the balance still counts.
        $this->actingAs($user)->put('/my/transactions/'.$old->reference, $this->form(['amount' => '12.00', 'holding' => 'account:'.$a->id, 'category_id' => $food->id]))->assertRedirect('/my/transactions/'.$old->reference);
        $this->assertSame('88.00', $this->balanceOf($a));
    }

    public function test_delete_restore_and_permanent_delete_with_redacted_history(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $t = $this->record($user, 'expense', '30.00', $a);

        $this->actingAs($user)->delete('/my/transactions/'.$t->reference)->assertRedirect('/my/transactions');
        $this->assertSoftDeleted('transactions', ['id' => $t->id]);
        $this->assertNotNull(DB::table('transactions')->where('id', $t->id)->value('deletion_batch_id'));
        $this->assertSame('100.00', $this->balanceOf($a));
        $this->actingAs($user)->get('/my/transactions/'.$t->reference)->assertNotFound();
        $this->actingAs($user)->get('/my/transactions?view=deleted')->assertOk()->assertSee($t->reference);

        $this->actingAs($user)->post('/my/transactions/'.$t->reference.'/restore')->assertRedirect('/my/transactions/'.$t->reference);
        $this->assertSame('70.00', $this->balanceOf($a));

        // Permanent delete only from the Recycle Bin.
        $this->actingAs($user)->delete('/my/transactions/'.$t->reference.'/permanent')->assertNotFound();
        $this->actingAs($user)->delete('/my/transactions/'.$t->reference);
        $this->actingAs($user)->delete('/my/transactions/'.$t->reference.'/permanent')->assertRedirect();
        $this->assertDatabaseMissing('transactions', ['id' => $t->id]);
        $this->assertSame(0, DB::table('activity_logs')->where('record_id', $t->id)->count(), 'Record ids are redacted (A1-06).');
        $this->assertDatabaseHas('activity_logs', ['record_reference' => $t->reference, 'event_type' => 'transactions.permanently_deleted']);
    }

    public function test_restore_waits_for_a_deleted_account(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $t = $this->record($user, 'expense', '30.00', $a);
        app(TransactionManager::class)->delete($user, $t);
        app(AccountManager::class)->delete($user, $a->refresh());

        $this->actingAs($user)->post('/my/transactions/'.$t->reference.'/restore')->assertSessionHasErrors('record');
        $this->assertSoftDeleted('transactions', ['id' => $t->id]);
    }

    public function test_filters_search_and_sorting(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '1000.00');
        $b = $this->cash($user, '0.00', name: 'Fixture Pocket');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $this->record($user, 'expense', '10.00', $a, $food, '2026-05-01T09:00');
        $this->record($user, 'income', '20.00', $b, null, '2026-05-15T09:00');
        $this->record($user, 'expense', '30.00', $b, $food, '2026-06-01T09:00', 'pending');

        $page = fn (array $q) => $this->actingAs($user)->get('/my/transactions?'.http_build_query($q))->assertOk();
        $page(['type' => 'income'])->assertSee('TXN-000002')->assertDontSee('TXN-000001');
        $page(['status' => 'pending'])->assertSee('TXN-000003')->assertDontSee('TXN-000002');
        $page(['holding' => 'account:'.$b->id])->assertSee('TXN-000002')->assertDontSee('TXN-000001');
        $page(['category' => $food->id])->assertSee('TXN-000001')->assertDontSee('TXN-000002');
        $page(['from' => '2026-05-10', 'to' => '2026-05-31'])->assertSee('TXN-000002')->assertDontSee('TXN-000003');
        $page(['min' => '15', 'max' => '25'])->assertSee('TXN-000002')->assertDontSee('TXN-000001');
        $page(['q' => 'TXN-000003'])->assertSee('TXN-000003')->assertDontSee('TXN-000001');
        $page(['sort' => 'amount', 'dir' => 'asc'])->assertSeeInOrder(['TXN-000001', 'TXN-000002', 'TXN-000003']);
        $page(['sort' => 'nonsense', 'type' => 'loan'])->assertSee('TXN-000001');
    }
}
