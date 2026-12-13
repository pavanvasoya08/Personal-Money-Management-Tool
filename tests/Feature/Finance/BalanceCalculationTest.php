<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\AccountManager;
use App\Services\Finance\BalanceService;
use App\Services\Finance\PeriodTotals;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/** Financial Calculation Rules: balances, card outstanding, period totals. Fictional figures. */
class BalanceCalculationTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_account_balance_follows_the_formula(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '10000.00');
        $b = $this->cash($user, '500.00');
        $this->assertSame('10000.00', $this->balanceOf($a));

        $this->record($user, 'income', '80000.00', $a);
        $this->record($user, 'expense', '25000.50', $a);
        $this->record($user, 'transfer', '10000.00', [$a, $b]);
        $this->record($user, 'expense', '999.00', $a, status: 'pending');

        // 10000 + 80000 − 25000.50 − 10000; the pending expense does not count.
        $this->assertSame('54999.50', $this->balanceOf($a));
        $this->assertSame('10500.00', $this->balanceOf($b));
    }

    public function test_transfers_are_never_income_or_expense(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $b = $this->cash($user);
        $this->record($user, 'income', '3000.00', $a, when: '2026-05-02T09:00');
        $this->record($user, 'expense', '1200.00', $a, when: '2026-05-03T09:00');
        $this->record($user, 'transfer', '700.00', [$a, $b], when: '2026-05-04T09:00');

        $totals = app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31');
        $this->assertSame(['income' => '3000.00', 'expense' => '1200.00', 'gross_expense' => '1200.00', 'refunds' => '0.00', 'net' => '1800.00', 'pending' => 0], $totals);
    }

    public function test_period_boundaries_are_local_midnight_in_the_users_timezone(): void
    {
        $user = $this->makeUser(); // Asia/Kolkata
        $a = $this->bankAccount($user);
        // 1 June 00:15 IST is 31 May 18:45 UTC: it belongs to June for this user.
        $this->record($user, 'expense', '100.00', $a, when: '2026-06-01T00:15');
        $this->record($user, 'expense', '40.00', $a, when: '2026-05-31T23:50');

        $this->assertSame('100.00', app(PeriodTotals::class)->forPeriod($user, '2026-06-01', '2026-06-30')['expense']);
        $this->assertSame('40.00', app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31')['expense']);
        $this->assertSame('2026-05-31 18:45:00', DB::table('transactions')->where('amount', '100.00')->value('occurred_at'));
    }

    public function test_credit_card_outstanding_and_bill_payment(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '50000.00');
        $card = $this->creditCard($user, '2000.00');

        $this->record($user, 'expense', '4500.00', $card);
        $this->assertSame('6500.00', $this->outstandingOf($card));
        $this->assertSame('50000.00', $this->balanceOf($a), 'A card spend does not touch the bank account.');

        // Bill payment is a transfer from the account to the card, never an expense.
        $this->record($user, 'transfer', '6000.00', [$a, $card]);
        $this->assertSame('500.00', $this->outstandingOf($card));
        $this->assertSame('44000.00', $this->balanceOf($a));
        $this->assertSame('4500.00', app(PeriodTotals::class)->forPeriod($user, '2026-05-01', '2026-05-31')['expense']);
    }

    public function test_prepaid_card_stores_the_negative_of_its_available_balance(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '5000.00');
        $card = $this->prepaidCard($user, '1000.00');
        $this->assertSame('-1000.00', $this->outstandingOf($card));

        $this->record($user, 'transfer', '2000.00', [$a, $card]);
        $this->record($user, 'expense', '300.00', $card);
        $this->assertSame('-2700.00', $this->outstandingOf($card)); // 2700 available
    }

    public function test_debit_card_spends_from_the_linked_account(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '9000.00');
        $card = $this->debitCard($user, $a);

        $t = $this->record($user, 'expense', '1500.00', $card);
        $this->assertSame($a->id, $t->source_account_id);
        $this->assertSame($card->id, $t->debit_card_id);
        $this->assertNull($t->source_card_id);
        $this->assertSame('7500.00', $this->balanceOf($a));
        $this->assertSame('0.00', $this->outstandingOf($card));
    }

    public function test_edit_delete_restore_keep_balances_in_step(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00');
        $b = $this->cash($user);
        $manager = app(TransactionManager::class);
        $t = $this->record($user, 'expense', '200.00', $a);
        $this->assertSame('800.00', $this->balanceOf($a));

        $manager->update($user, $t, ['type' => 'transfer', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '350.00', 'from' => 'account:'.$a->id, 'to' => 'account:'.$b->id]);
        $this->assertSame('650.00', $this->balanceOf($a));
        $this->assertSame('350.00', $this->balanceOf($b));

        $manager->delete($user, $t->refresh());
        $this->assertSame('1000.00', $this->balanceOf($a));
        $this->assertSame('0.00', $this->balanceOf($b));

        $manager->restore($user, $t->refresh());
        $this->assertSame('650.00', $this->balanceOf($a));

        // Completing a pending entry makes it count.
        $p = $this->record($user, 'expense', '50.00', $a, status: 'pending');
        $this->assertSame('650.00', $this->balanceOf($a));
        $manager->update($user, $p, ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-11T10:00', 'amount' => '50.00', 'holding' => 'account:'.$a->id, 'category_id' => $p->category_id]);
        $this->assertSame('600.00', $this->balanceOf($a));
    }

    public function test_changing_the_opening_balance_recalculates(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00', '2026-04-01');
        $this->record($user, 'income', '100.00', $a);

        app(AccountManager::class)->update($user, $a, [
            'name' => $a->name, 'bank_institution_id' => $a->bank_institution_id, 'bank_account_subtype' => 'savings',
            'opening_balance' => '-250.00', 'opening_balance_date' => '2026-04-01', 'status' => 'active', 'include_in_net_worth' => true,
        ]);
        $this->assertSame('-150.00', $this->balanceOf($a));
    }

    public function test_recalculation_is_idempotent_and_the_nightly_check_repairs_drift(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '100.00');
        $this->record($user, 'income', '0.10', $a);
        $this->record($user, 'income', '0.20', $a);
        $this->assertSame('100.30', $this->balanceOf($a), 'Decimal sums are exact.');

        DB::transaction(function () use ($a): void {
            app(BalanceService::class)->lock([$a->id], []);
            app(BalanceService::class)->recalculate([$a->id, $a->id], []);
            app(BalanceService::class)->recalculate([$a->id], []);
        });
        $this->assertSame('100.30', $this->balanceOf($a));

        DB::table('accounts')->where('id', $a->id)->update(['current_balance' => '1.00']);
        $this->artisan('pmm:verify-balances', ['--dry-run' => true])->expectsOutputToContain('1 difference found')->assertSuccessful();
        $this->assertSame('1.00', $this->balanceOf($a));
        $this->artisan('pmm:verify-balances')->expectsOutputToContain('1 difference repaired')->assertSuccessful();
        $this->assertSame('100.30', $this->balanceOf($a));
    }

    public function test_balances_and_totals_ignore_other_users(): void
    {
        $alice = $this->makeUser();
        $bob = $this->makeUser();
        $a = $this->bankAccount($alice, '100.00');
        $b = $this->bankAccount($bob, '100.00');
        $this->record($bob, 'income', '5000.00', $b);

        $this->assertSame('100.00', $this->balanceOf($a));
        $this->assertSame('0.00', app(PeriodTotals::class)->forPeriod($alice, '2026-05-01', '2026-05-31')['income']);
    }
}
