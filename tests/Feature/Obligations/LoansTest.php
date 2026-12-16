<?php

namespace Tests\Feature\Obligations;

use App\Models\Loan;
use App\Models\Transaction;
use App\Services\Finance\CategoryTotals;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\SystemCategories;
use App\Services\Finance\TransactionManager;
use App\Services\Obligations\LoanLedger;
use App\Services\Obligations\LoanManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Money lent and borrowed (Financial Calculation Rules, "Lending, borrowing, repayments and partial payments";
 * D-09 write-offs). Only interest, fees and write-offs reach income or expense; principal never does.
 */
class LoansTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
    }

    private function loan(string $direction, string $amount, array $extra = []): array
    {
        $user = $extra['user'] ?? $this->makeUser();
        $account = $extra['account'] ?? $this->bankAccount($user, '100000.00');
        $loan = app(LoanManager::class)->create($user, [
            'direction' => $direction, 'contact_id' => $this->contact($user)->id, 'principal' => $amount, 'account' => 'account:'.$account->id,
            'occurred_at' => $extra['occurred_at'] ?? '2026-05-02T10:00', 'interest_type' => $extra['interest_type'] ?? 'none',
            'interest_rate_annual' => $extra['rate'] ?? null, 'interest_fixed_amount' => $extra['fixed'] ?? null, 'due_date' => $extra['due'] ?? null,
        ]);

        return [$user, $account, $loan];
    }

    public function test_lending_repayments_and_interest_follow_the_rules_example(): void
    {
        [$user, $account, $loan] = $this->loan('lent', '20000', ['interest_type' => 'fixed_amount', 'fixed' => '500']);
        $this->assertSame('LND-000001', $loan->reference);
        $this->assertSame('80000.00', $this->balanceOf($account));
        $this->assertSame(['0.00', '0.00'], [$this->totals($user)['income'], $this->totals($user)['expense']], 'Lending is never income or expense.');

        app(LoanManager::class)->repay($user, $loan, ['amount' => '8000', 'principal_part' => '8000', 'interest_part' => '0', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$account->id]);
        $f = LoanLedger::figures($loan->refresh());
        $this->assertSame(['8000.00', '12000.00', 'partially_settled'], [$f['repaid'], $f['outstanding_principal'], $f['status']], 'Total repaid is 8,000, not 28,000.');

        // 12,500 including 500 interest: interest first, then principal, and it settles the loan.
        app(LoanManager::class)->repay($user, $loan, ['amount' => '12500', 'occurred_at' => '2026-05-10T10:00', 'account' => 'account:'.$account->id]);
        $f = LoanLedger::figures($loan->refresh());
        $this->assertSame(['settled', '0.00', '0.00', '500.00'], [$loan->status, $f['outstanding'], $f['outstanding_principal'], $f['interest_repaid']]);
        $this->assertSame('100500.00', $this->balanceOf($account));
        $this->assertSame('500.00', $this->totals($user)['income'], 'Only the interest is income.');
        $this->assertSame('settlement', DB::table('obligation_payments')->where('loan_id', $loan->id)->orderByDesc('created_at')->value('purpose'));

        app(SystemCategories::class)->ensureFor($user);
        $interestReceived = DB::table('categories')->where('user_id', $user->id)->where('system_key', 'interest_received')->value('id');
        $this->assertSame('500.00', app(CategoryTotals::class)->forPeriod($user, 'income', '2026-05-01', '2026-05-31')[$interestReceived]);

        $this->expectException(FinanceRuleViolation::class);
        app(LoanManager::class)->repay($user, $loan, ['amount' => '1', 'occurred_at' => '2026-05-11T10:00', 'account' => 'account:'.$account->id]);
    }

    public function test_borrowing_with_entered_interest_and_simple_interest_figures(): void
    {
        [$user, $account, $loan] = $this->loan('borrowed', '50000', ['interest_type' => 'simple', 'rate' => '12']);
        $this->assertSame('BRW-000001', $loan->reference);
        $this->assertSame('150000.00', $this->balanceOf($account));
        $this->assertSame('0.00', $this->totals($user)['income'], 'Borrowing is never income.');

        app(LoanManager::class)->repay($user, $loan, ['amount' => '10300', 'principal_part' => '10000', 'interest_part' => '300', 'occurred_at' => '2026-05-12T10:00', 'account' => 'account:'.$account->id]);
        $this->assertSame('139700.00', $this->balanceOf($account));
        $this->assertSame('300.00', $this->totals($user)['expense'], 'Only the interest is expense.');
        $this->assertSame('40000.00', LoanLedger::figures($loan->refresh())['outstanding_principal']);

        // Rules example: 1,00,000 at 12% from 1 Jan 2027 to 1 Jul 2027 (181 days) → 5,950.68.
        [, , $dated] = $this->loan('lent', '100000', ['user' => $user, 'account' => $account, 'interest_type' => 'simple', 'rate' => '12', 'due' => '2027-07-01', 'occurred_at' => '2027-01-01T00:00']);
        $f = LoanLedger::figures($dated);
        $this->assertSame(['5950.68', '105950.68'], [$f['interest_due'], $f['amount_due']]);
    }

    public function test_repayments_are_validated(): void
    {
        [$user, $account, $loan] = $this->loan('lent', '1000');
        $repay = fn (array $data) => $this->actingAs($user)->post('/my/loans/'.$loan->reference.'/repayments', $data + ['occurred_at' => '2026-05-10T10:00', 'account' => 'account:'.$account->id]);

        $repay(['amount' => '1000.01'])->assertSessionHasErrors('amount');
        $repay(['amount' => '100', 'principal_part' => '50', 'interest_part' => '50'])->assertSessionHasErrors('interest_part');
        $repay(['amount' => '100', 'principal_part' => '60', 'interest_part' => '0'])->assertSessionHasErrors('principal_part');
        $repay(['amount' => '100', 'occurred_at' => '2026-05-01T09:00'])->assertSessionHasErrors('occurred_at');
        $this->assertSame(1, $this->transactionCount($user), 'Only the money lent was recorded.');
    }

    public function test_d09_write_offs_close_the_loan_without_moving_money(): void
    {
        [$user, $account, $lent] = $this->loan('lent', '12000');
        app(LoanManager::class)->writeOff($user, $lent, ['occurred_at' => '2026-05-14T10:00']);
        $this->assertSame('written_off', $lent->refresh()->status);
        $this->assertSame('88000.00', $this->balanceOf($account), 'No balance moves.');
        $this->assertSame('12000.00', $this->totals($user)['expense'], 'The remaining principal is an expense.');
        $writeOff = Transaction::query()->ownedBy($user)->where('write_off_loan_id', $lent->id)->sole();
        $this->assertSame('loans_written_off', DB::table('categories')->where('id', $writeOff->category_id)->value('system_key'));

        [$other, $otherAccount, $borrowed] = $this->loan('borrowed', '40000');
        app(LoanManager::class)->writeOff($other, $borrowed, ['occurred_at' => '2026-05-14T10:00']);
        $this->assertSame('40000.00', $this->totals($other)['income'], 'Forgiven debt is income.');
        $this->assertSame('140000.00', $this->balanceOf($otherAccount));

        // Deleting the write-off reopens the loan.
        app(TransactionManager::class)->delete($user, $writeOff);
        $this->assertSame('open', $lent->refresh()->status);
    }

    public function test_entries_follow_the_loan_and_cannot_be_changed_on_their_own(): void
    {
        [$user, $account, $loan] = $this->loan('lent', '5000');
        app(LoanManager::class)->repay($user, $loan, ['amount' => '2000', 'occurred_at' => '2026-05-10T10:00', 'account' => 'account:'.$account->id]);
        $disbursement = Transaction::query()->ownedBy($user)->where('type', 'obligation_out')->sole();
        $repayment = Transaction::query()->ownedBy($user)->where('type', 'obligation_in')->sole();

        $this->actingAs($user)->delete('/my/transactions/'.$disbursement->reference)->assertSessionHasErrors();
        $this->assertNotSoftDeleted('transactions', ['id' => $disbursement->id]);
        $this->actingAs($user)->get('/my/transactions/'.$repayment->reference.'/edit')->assertRedirect('/my/transactions/'.$repayment->reference);
        $this->actingAs($user)->put('/my/transactions/'.$repayment->reference, ['type' => 'income', 'status' => 'completed', 'amount' => '1', 'occurred_at' => '2026-05-10T10:00', 'holding' => 'account:'.$account->id])
            ->assertSessionHasErrors();

        // Deleting a repayment recalculates the loan; restoring it does the same.
        app(TransactionManager::class)->delete($user, $repayment);
        $this->assertSame(['open', '5000.00'], [$loan->refresh()->status, (string) $loan->outstanding_amount]);
        app(TransactionManager::class)->restore($user, Transaction::onlyTrashed()->findOrFail($repayment->id));
        $this->assertSame(['partially_settled', '3000.00'], [$loan->refresh()->status, (string) $loan->outstanding_amount]);

        // The loan goes to the Recycle Bin with its entries, and comes back with them.
        $this->actingAs($user)->delete('/my/loans/'.$loan->reference)->assertRedirect();
        $this->assertSame(0, $this->transactionCount($user));
        $this->assertSame('100000.00', $this->balanceOf($account));
        $this->actingAs($user)->post('/my/loans/'.$loan->reference.'/restore')->assertRedirect();
        $this->assertSame(2, $this->transactionCount($user));
        $this->assertSame('97000.00', $this->balanceOf($account));

        $this->actingAs($user)->delete('/my/loans/'.$loan->reference);
        $this->actingAs($user)->delete('/my/loans/'.$loan->reference.'/permanent')->assertRedirect();
        $this->assertDatabaseMissing('loans', ['id' => $loan->id]);
        $this->assertSame(0, DB::table('transactions')->where('user_id', $user->id)->count());
    }

    public function test_screens_render_and_nobody_else_can_reach_a_loan(): void
    {
        [$user, $account, $loan] = $this->loan('lent', '5000', ['due' => '2026-05-01', 'occurred_at' => '2026-04-20T10:00']);
        $this->actingAs($user)->get('/my/loans')->assertOk()->assertSee($loan->reference)->assertSee('Overdue');
        $this->actingAs($user)->get('/my/loans/'.$loan->reference)->assertOk()->assertSee('Record money received back');
        $this->actingAs($user)->get('/my/loans/create')->assertOk();
        $this->actingAs($user)->get('/my/loans/'.$loan->reference.'/edit')->assertOk();

        foreach ($this->others() as $other) {
            $this->flushSession();
            $this->actingAs($other);
            $this->get('/my/loans/'.$loan->reference)->assertNotFound();
            $this->post('/my/loans/'.$loan->reference.'/repayments', ['amount' => '1', 'occurred_at' => '2026-05-10T10:00', 'account' => 'account:'.$account->id])->assertNotFound();
            $this->post('/my/loans/'.$loan->reference.'/write-off', ['occurred_at' => '2026-05-10T10:00'])->assertNotFound();
            $this->delete('/my/loans/'.$loan->reference)->assertNotFound();
            $this->get('/my/loans')->assertOk()->assertDontSee($loan->reference);
        }
        $this->assertSame(1, $this->transactionCount($user));
        $this->assertNotSoftDeleted('loans', ['id' => $loan->id]);
    }
}
