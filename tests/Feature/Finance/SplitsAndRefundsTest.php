<?php

namespace Tests\Feature\Finance;

use App\Models\Transaction;
use App\Services\Finance\CategoryTotals;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\PeriodTotals;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 7 transaction behaviour: splits, refunds and the failed and cancelled statuses (Financial Calculation
 * Rules T-10 to T-15, D-08). Fictional fixtures only.
 */
class SplitsAndRefundsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_t10_a_split_counts_once_in_totals_and_by_part_in_categories(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '10000.00');
        $groceries = $this->category($user, 'expense', 'Fixture Groceries');
        $household = $this->category($user, 'expense', 'Fixture Household');

        $t = $this->recordSplit($user, 'expense', '6000.00', $a, [[$groceries, '4500.00'], [$household, '1500.00']]);

        $this->assertTrue($t->is_split);
        $this->assertNull($t->category_id, 'A split parent has no category of its own.');
        $this->assertSame(2, DB::table('transaction_splits')->where('transaction_id', $t->id)->count());
        $this->assertSame('4000.00', $this->balanceOf($a), 'The balance falls by the parent amount once.');
        $this->assertSame('6000.00', app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31')['expense']);
        $this->assertSame([$groceries->id => '4500.00', $household->id => '1500.00'], app(CategoryTotals::class)->forPeriod($user, 'expense', '2026-05-01', '2026-05-31'));
    }

    public function test_t10_parts_must_add_up_exactly_and_need_two_rows_of_the_right_kind(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $groceries = $this->category($user, 'expense', 'Fixture Groceries');
        $household = $this->category($user, 'expense', 'Fixture Household');
        $salary = $this->category($user, 'income', 'Fixture Salary');
        $base = ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '6,000.00', 'holding' => 'account:'.$a->id, 'split' => '1'];

        $this->actingAs($user)->post('/my/transactions', $base + ['splits' => [['category_id' => $groceries->id, 'amount' => '4,500.00'], ['category_id' => $household->id, 'amount' => '1499.99']]])
            ->assertSessionHasErrors('splits');
        $this->actingAs($user)->post('/my/transactions', $base + ['splits' => [['category_id' => $groceries->id, 'amount' => '6000'], ['category_id' => '', 'amount' => '', 'note' => '']]])
            ->assertSessionHasErrors('splits');
        $this->actingAs($user)->post('/my/transactions', $base + ['splits' => [['category_id' => $groceries->id, 'amount' => '3000'], ['category_id' => $salary->id, 'amount' => '3000']]])
            ->assertSessionHasErrors('splits.1.category_id');
        $this->actingAs($user)->post('/my/transactions', $base + ['splits' => [['category_id' => $groceries->id, 'amount' => '6000'], ['category_id' => $household->id, 'amount' => '0']]])
            ->assertSessionHasErrors('splits.1.amount');
        $this->assertSame(0, Transaction::query()->ownedBy($user)->count());

        // Blank rows are ignored; grouping commas are accepted.
        $this->actingAs($user)->post('/my/transactions', $base + ['splits' => [
            ['category_id' => $groceries->id, 'amount' => '4,500.00', 'note' => 'Fixture staples'], ['category_id' => '', 'amount' => ''], ['category_id' => $household->id, 'amount' => '1500'],
        ]])->assertRedirect('/my/transactions/TXN-000001');
        $this->assertSame(['Fixture staples', null], DB::table('transaction_splits')->orderBy('created_at')->pluck('note')->all());

        $this->actingAs($user)->get('/my/transactions/TXN-000001')->assertOk()->assertSee('Split across categories')->assertSee('Fixture Household')->assertSee('₹4,500.00');
        $this->actingAs($user)->get('/my/transactions/TXN-000001/edit')->assertOk()->assertSee('Fixture staples');
        $this->actingAs($user)->get('/my/transactions?category='.$household->id)->assertOk()->assertSee('TXN-000001');
    }

    public function test_split_rows_go_to_the_recycle_bin_and_back_with_their_parent(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '10000.00');
        $g = $this->category($user, 'expense', 'Fixture Groceries');
        $h = $this->category($user, 'expense', 'Fixture Household');
        $t = $this->recordSplit($user, 'expense', '600.00', $a, [[$g, '400.00'], [$h, '200.00']]);
        $manager = app(TransactionManager::class);

        $manager->delete($user, $t);
        $batch = DB::table('transactions')->where('id', $t->id)->value('deletion_batch_id');
        $this->assertSame(2, DB::table('transaction_splits')->where('transaction_id', $t->id)->where('deletion_batch_id', $batch)->count());
        $this->assertSame([], app(CategoryTotals::class)->forPeriod($user, 'expense', '2026-05-01', '2026-05-31'));
        $this->assertSame('10000.00', $this->balanceOf($a));

        $manager->restore($user, Transaction::onlyTrashed()->findOrFail($t->id));
        $this->assertSame(2, DB::table('transaction_splits')->where('transaction_id', $t->id)->whereNull('deleted_at')->count());
        $this->assertSame('9400.00', $this->balanceOf($a));

        $manager->delete($user, $t->refresh());
        $manager->forceDelete($user, Transaction::onlyTrashed()->findOrFail($t->id));
        $this->assertSame(0, DB::table('transaction_splits')->where('transaction_id', $t->id)->count(), 'Split rows cascade with a permanent delete.');
    }

    public function test_a_category_used_by_a_split_cannot_be_deleted_permanently(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $g = $this->category($user, 'expense', 'Fixture Groceries');
        $h = $this->category($user, 'expense', 'Fixture Household');
        $this->recordSplit($user, 'expense', '600.00', $a, [[$g, '400.00'], [$h, '200.00']]);

        $this->actingAs($user)->delete('/my/categories/'.$h->id)->assertSessionHasErrors();
        $this->assertNotSoftDeleted('categories', ['id' => $h->id]);
    }

    public function test_t11_t12_a_refund_reduces_expense_in_the_month_it_is_received(): void
    {
        $user = $this->makeUser();
        $card = $this->creditCard($user, date: '2026-03-01');
        $shoes = $this->record($user, 'expense', '4000.00', $card, when: '2026-03-28T18:00', status: 'completed');
        $totals = app(PeriodTotals::class);

        $this->refund($user, $shoes, '4000.00', when: '2026-04-05T11:00');

        $march = $totals->forPeriod($user, '2026-03-01', '2026-03-31');
        $april = $totals->forPeriod($user, '2026-04-01', '2026-04-30');
        $this->assertSame('4000.00', $march['expense'], 'The original month never changes.');
        $this->assertSame('-4000.00', $april['expense']);
        $this->assertSame('4000.00', $april['refunds']);
        $this->assertSame('0.00', $april['gross_expense']);
        $this->assertSame('0.00', $this->outstandingOf($card), 'The card outstanding returns to its earlier level.');
        $this->assertSame([$shoes->category_id => '-4000.00'], app(CategoryTotals::class)->forPeriod($user, 'expense', '2026-04-01', '2026-04-30'));

        // T-11: same month.
        $a = $this->cash($user, '5000.00');
        $lamp = $this->record($user, 'expense', '4000.00', $a, when: '2026-05-02T10:00');
        $this->refund($user, $lamp, '1000.00', when: '2026-05-09T10:00');
        $this->assertSame('3000.00', $totals->forPeriod($user, '2026-05-01', '2026-05-31')['expense']);
        $this->assertSame('2000.00', $this->balanceOf($a));
    }

    public function test_t13_refunds_cannot_exceed_the_expense(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $t = $this->record($user, 'expense', '4000.00', $a);
        $this->refund($user, $t, '3000.00');

        try {
            $this->refund($user, $t, '1500.00');
            $this->fail('The second refund should be refused.');
        } catch (FinanceRuleViolation $e) {
            $this->assertSame('amount', $e->field);
            $this->assertStringContainsString('₹1,000.00', $e->getMessage());
        }
        // A failed refund does not use up the limit.
        $this->refund($user, $t, '1000.00', status: 'failed');
        $this->refund($user, $t, '1000.00');
        $this->assertSame(['refunded' => '4000.00', 'refundable' => '0.00'], app(TransactionManager::class)->refundState($t));
    }

    public function test_t14_t15_a_split_expense_is_refunded_in_proportion(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '20000.00');
        $g = $this->category($user, 'expense', 'Fixture Groceries');
        $h = $this->category($user, 'expense', 'Fixture Household');
        $x = $this->category($user, 'expense', 'Fixture Extra');

        $t = $this->recordSplit($user, 'expense', '6000.00', $a, [[$g, '4500.00'], [$h, '1500.00']]);
        $r = $this->refund($user, $t, '1000.00');
        $this->assertTrue($r->is_split);
        $this->assertSame([$g->id => '750.00', $h->id => '250.00'], DB::table('transaction_splits')->where('transaction_id', $r->id)->pluck('amount', 'category_id')->map(fn ($v) => (string) $v)->all());

        $three = $this->recordSplit($user, 'expense', '3000.00', $a, [[$g, '1000.00'], [$h, '1000.00'], [$x, '1000.00']], when: '2026-05-11T10:00');
        $r3 = $this->refund($user, $three, '100.00');
        $this->assertSame(['33.34', '33.33', '33.33'], DB::table('transaction_splits')->where('transaction_id', $r3->id)->orderBy('created_at')->pluck('amount')->map(fn ($v) => (string) $v)->all());
    }

    public function test_refund_rules_date_status_and_ownership(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $pending = $this->record($user, 'expense', '500.00', $a, status: 'pending');
        $income = $this->record($user, 'income', '500.00', $a);
        $t = $this->record($user, 'expense', '500.00', $a, when: '2026-05-10T10:30');

        foreach ([[$pending, '2026-05-20T10:00'], [$t, '2026-05-10T10:29']] as [$original, $when]) {
            try {
                $this->refund($user, $original, '100.00', $a, $when);
                $this->fail('Refused: '.$original->reference);
            } catch (FinanceRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
        $this->actingAs($user)->post('/my/transactions', ['type' => 'refund', 'refund_of' => $income->reference, 'status' => 'completed', 'occurred_at' => '2026-05-20T10:00', 'amount' => '10', 'holding' => 'account:'.$a->id])
            ->assertSessionHasErrors('refund_of');

        // The refund screen starts from the expense; a different account may receive it.
        $wallet = $this->cash($user);
        $this->actingAs($user)->get('/my/transactions/create?refund_of='.$t->reference)->assertOk()->assertSee('Refund of')->assertSee('Can still refund');
        $this->actingAs($user)->post('/my/transactions', ['type' => 'refund', 'refund_of' => $t->reference, 'status' => 'completed', 'occurred_at' => '2026-05-20T10:00', 'amount' => '200', 'holding' => 'account:'.$wallet->id])
            ->assertRedirect();
        $refund = Transaction::query()->ownedBy($user)->where('type', 'refund')->sole();
        $this->assertSame($t->id, $refund->refund_of_transaction_id);
        $this->assertSame($t->category_id, $refund->category_id, 'A refund takes the expense category.');
        $this->assertSame('200.00', $this->balanceOf($wallet));
        $this->actingAs($user)->get('/my/transactions/'.$t->reference)->assertOk()->assertSee($refund->reference)->assertSee('Can still refund');

        // Nobody can refund someone else's expense.
        $other = $this->makeUser();
        $theirs = $this->cash($other);
        $this->flushSession();
        $this->actingAs($other)->get('/my/transactions/create?refund_of='.$t->reference)->assertNotFound();
        $this->actingAs($other)->post('/my/transactions', ['type' => 'refund', 'refund_of' => $t->reference, 'status' => 'completed', 'occurred_at' => '2026-05-20T10:00', 'amount' => '10', 'holding' => 'account:'.$theirs->id])
            ->assertSessionHasErrors('refund_of');
    }

    public function test_an_expense_with_refunds_keeps_its_shape_and_passes_category_changes_on(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $food = $this->category($user, 'expense', 'Fixture Food');
        $other = $this->category($user, 'expense', 'Fixture Other');
        $t = $this->record($user, 'expense', '1000.00', $a, $food, '2026-05-10T10:30');
        $r = $this->refund($user, $t, '400.00', when: '2026-05-15T10:00');
        $manager = app(TransactionManager::class);
        $form = fn (array $o) => $o + ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '1000.00', 'holding' => 'account:'.$a->id, 'category_id' => $food->id];

        foreach ([['amount' => '399.99'], ['status' => 'pending'], ['type' => 'income'], ['occurred_at' => '2026-05-16T10:00']] as $bad) {
            try {
                $manager->update($user, $t->refresh(), $form($bad));
                $this->fail('Refused: '.json_encode($bad));
            } catch (FinanceRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
        $this->actingAs($user)->delete('/my/transactions/'.$t->reference)->assertSessionHasErrors();
        $this->assertNotSoftDeleted('transactions', ['id' => $t->id]);

        $manager->update($user, $t->refresh(), $form(['category_id' => $other->id]));
        $this->assertSame($other->id, $r->refresh()->category_id, 'The refund follows the expense category.');
        $this->assertDatabaseHas('transaction_corrections', ['transaction_id' => $r->id, 'action' => 'updated']);

        // Restoring a refund whose expense is gone is refused.
        $manager->delete($user, $r);
        $manager->delete($user, $t->refresh());
        $this->expectException(FinanceRuleViolation::class);
        $manager->restore($user, Transaction::onlyTrashed()->findOrFail($r->id));
    }

    public function test_failed_and_cancelled_entries_never_count(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00');
        $this->record($user, 'expense', '100.00', $a, status: 'failed');
        $this->record($user, 'expense', '200.00', $a, status: 'cancelled');

        $this->assertSame('1000.00', $this->balanceOf($a));
        $this->assertSame('0.00', app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31')['expense']);
        $this->actingAs($user)->get('/my/transactions?status=cancelled')->assertOk()->assertSee('TXN-000002')->assertDontSee('TXN-000001');
    }
}
