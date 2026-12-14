<?php

namespace Tests\Feature\Obligations;

use App\Models\Emi;
use App\Models\EmiInstallment;
use App\Models\Transaction;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Obligations\EmiLedger;
use App\Services\Obligations\EmiManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * EMI plans (Financial Calculation Rules, EMI and D-07). Principal repayments are never another expense;
 * interest and fees are. A card EMI adds only interest and fees to the card.
 */
class EmiTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-05-15 06:00:00', new \DateTimeZone('UTC')));
    }

    private function installment(Emi $emi, int $no): EmiInstallment
    {
        return EmiInstallment::query()->where('emi_id', $emi->id)->where('installment_no', $no)->sole();
    }

    public function test_a_loan_paid_into_an_account_and_its_installments(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Home Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '500000',
            'interest_rate_annual' => '9', 'tenure_months' => 60, 'first_due_date' => '2026-06-05', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$savings->id,
        ]);
        $this->assertSame(['active', '10379.18', 60], [$emi->status, (string) $emi->emi_amount, $emi->tenure_months]);
        $this->assertSame('600000.00', $this->balanceOf($savings));
        $this->assertSame(['0.00', '0.00'], [$this->totals($user)['income'], $this->totals($user)['expense']], 'A loan credited to an account is not income.');
        $this->assertSame(['2026-06-05', '3750.00', '6629.18'], [$this->installment($emi, 1)->due_date->format('Y-m-d'), (string) $this->installment($emi, 1)->interest_component, (string) $this->installment($emi, 1)->principal_component]);
        $this->assertSame('10378.97', (string) $this->installment($emi, 60)->amount_due);

        app(EmiManager::class)->payInstallment($user, $emi, $this->installment($emi, 1), ['amount' => '10379.18', 'occurred_at' => '2026-06-05T10:00', 'holding' => 'account:'.$savings->id]);
        $this->assertSame('paid', $this->installment($emi, 1)->status);
        $this->assertSame('589620.82', $this->balanceOf($savings));
        $this->assertSame('3750.00', $this->totals($user, '2026-06-01', '2026-06-30')['expense'], 'Paying ₹10,379.18 adds ₹3,750.00 to expenses.');
        $this->assertSame('493370.82', (string) $emi->refresh()->outstanding_principal);

        // Prepay 50,000 and keep the EMI: 52 more installments, the last one ₹7,160.14 (rules example).
        app(EmiManager::class)->prepay($user, $emi, ['amount' => '50000', 'keep' => 'emi', 'occurred_at' => '2026-06-10T10:00', 'holding' => 'account:'.$savings->id]);
        $emi->refresh();
        $this->assertSame('443370.82', (string) $emi->outstanding_principal);
        $this->assertSame(53, EmiInstallment::query()->where('emi_id', $emi->id)->count());
        $this->assertSame('7160.14', (string) $this->installment($emi, 53)->amount_due);
        $this->assertSame('2030-10-05', $this->installment($emi, 53)->due_date->format('Y-m-d'));
        $this->assertSame('3750.00', $this->totals($user, '2026-06-01', '2026-06-30')['expense'], 'A prepayment is principal only.');
    }

    public function test_keeping_the_tenure_lowers_the_emi_and_foreclosure_charges_count_as_expense(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Loan', 'source' => 'other', 'disbursement_mode' => 'to_account', 'principal' => '500000', 'interest_rate_annual' => '9',
            'tenure_months' => 60, 'first_due_date' => '2026-06-05', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$savings->id,
        ]);
        app(EmiManager::class)->payInstallment($user, $emi, $this->installment($emi, 1), ['amount' => '10379.18', 'occurred_at' => '2026-06-05T10:00', 'holding' => 'account:'.$savings->id]);
        app(EmiManager::class)->prepay($user, $emi, ['amount' => '50000', 'keep' => 'tenure', 'occurred_at' => '2026-06-10T10:00', 'holding' => 'account:'.$savings->id]);
        $this->assertSame('9327.31', (string) $emi->refresh()->emi_amount);
        $this->assertSame(60, EmiInstallment::query()->where('emi_id', $emi->id)->count());

        app(EmiManager::class)->foreclose($user, $emi, ['fee_part' => '2000', 'occurred_at' => '2026-06-20T10:00', 'holding' => 'account:'.$savings->id]);
        $emi->refresh();
        $this->assertSame(['foreclosed', '0.00'], [$emi->status, (string) $emi->outstanding_principal]);
        $this->assertSame(59, EmiInstallment::query()->where('emi_id', $emi->id)->where('status', 'waived')->count());
        $this->assertSame('5750.00', $this->totals($user, '2026-06-01', '2026-06-30')['expense'], 'Interest 3,750 + foreclosure charge 2,000.');
        $this->assertSame('94250.00', $this->balanceOf($savings), '6,00,000 − 10,379.18 − 50,000 − (4,43,370.82 + 2,000).');
    }

    public function test_card_emi_adds_only_interest_and_fees_to_the_card(): void
    {
        $user = $this->makeUser();
        $card = $this->creditCard($user, '0.00', '200000.00');
        $savings = $this->bankAccount($user, '100000.00');
        $this->record($user, 'expense', '60000.00', $card, null, '2026-05-01T10:00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Phone', 'source' => 'card_emi', 'card_id' => $card->id, 'principal' => '60000', 'interest_rate_annual' => '15',
            'tenure_months' => 6, 'first_due_date' => '2026-06-01',
        ]);
        $this->assertSame('active', $emi->status);
        $this->assertSame('60000.00', $this->outstandingOf($card), 'Creating the plan moves nothing.');

        app(EmiManager::class)->payInstallment($user, $emi, $this->installment($emi, 1), ['amount' => '10811.85', 'principal_part' => '9692.03', 'interest_part' => '750.00', 'fee_part' => '369.82', 'occurred_at' => '2026-06-01T10:00']);
        $this->assertSame('61119.82', $this->outstandingOf($card), 'Only interest and fees are added to the card.');
        $this->assertSame('1119.82', $this->totals($user, '2026-06-01', '2026-06-30')['expense']);
        $this->assertSame('100000.00', $this->balanceOf($savings));

        $this->record($user, 'transfer', '10811.85', [$savings, $card], null, '2026-06-10T10:00');
        $this->assertSame('50307.97', $this->outstandingOf($card), 'Equal to the principal still owed (60,000 − 9,692.03).');
        $this->assertSame('1119.82', $this->totals($user, '2026-06-01', '2026-06-30')['expense'], 'Paying the card bill is never an expense.');
    }

    public function test_d07_a_loan_paid_to_the_seller_counts_the_purchase_once(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '300000.00');
        $vehicle = $this->category($user, 'expense', 'Fixture Vehicle');
        $this->record($user, 'expense', '200000.00', $savings, $vehicle, '2026-05-03T10:00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Car Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_seller', 'principal' => '700000', 'interest_rate_annual' => '9.5',
            'tenure_months' => 60, 'first_due_date' => '2026-06-03', 'occurred_at' => '2026-05-03T11:00',
            'purchases' => [['category_id' => $vehicle->id, 'amount' => '700000', 'description' => 'Car paid by the lender']],
        ]);
        $this->assertSame(['active', '14701.30'], [$emi->status, (string) $emi->emi_amount]);
        $this->assertSame('100000.00', $this->balanceOf($savings), 'The lender paid the seller: no account balance moved.');
        $this->assertSame('900000.00', $this->totals($user)['expense'], 'Down payment + funded purchase, once.');
        $funded = Transaction::query()->ownedBy($user)->where('funding_emi_id', $emi->id)->sole();
        $this->assertNull($funded->source_account_id);

        // Purchases must add up to the principal; a funded purchase cannot be deleted on its own.
        $this->actingAs($user)->delete('/my/transactions/'.$funded->reference)->assertSessionHasErrors();
        try {
            app(EmiManager::class)->create($user, ['name' => 'Fixture Short', 'source' => 'other', 'disbursement_mode' => 'to_seller', 'principal' => '1000', 'interest_rate_annual' => '10',
                'tenure_months' => 10, 'first_due_date' => '2026-06-03', 'occurred_at' => '2026-05-03T11:00', 'purchases' => [['category_id' => $vehicle->id, 'amount' => '999']]]);
            $this->fail('Purchases below the principal must be refused.');
        } catch (FinanceRuleViolation $e) {
            $this->assertSame('purchases', $e->field);
        }
        $this->assertSame(1, Emi::query()->ownedBy($user)->count(), 'Nothing of the refused plan was kept.');

        // The plan and its entries move to the Recycle Bin together.
        $this->actingAs($user)->delete('/my/emi/'.$emi->reference)->assertRedirect();
        $this->assertSoftDeleted('transactions', ['id' => $funded->id]);
        $this->assertSame('200000.00', $this->totals($user)['expense']);
        $this->actingAs($user)->post('/my/emi/'.$emi->reference.'/restore')->assertRedirect();
        $this->assertNotSoftDeleted('transactions', ['id' => $funded->id]);
        $this->assertSame(60, EmiInstallment::query()->where('emi_id', $emi->id)->count());
    }

    public function test_installment_payments_are_capped_and_deleting_one_reopens_it(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '12000', 'interest_rate_annual' => '0',
            'tenure_months' => 3, 'first_due_date' => '2026-05-17', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$savings->id,
        ]);
        $first = $this->installment($emi, 1);
        $this->assertSame('due', $first->status, 'Within the reminder lead time.');
        $this->actingAs($user)->post('/my/emi/'.$emi->reference.'/payments', ['installment' => $first->id, 'amount' => '4000.01', 'occurred_at' => '2026-05-20T10:00', 'holding' => 'account:'.$savings->id])
            ->assertSessionHasErrors('amount');
        $this->actingAs($user)->post('/my/emi/'.$emi->reference.'/payments', ['installment' => $first->id, 'amount' => '1500', 'occurred_at' => '2026-05-20T10:00', 'holding' => 'account:'.$savings->id])
            ->assertRedirect('/my/emi/'.$emi->reference);
        $this->assertSame(['partially_paid', '1500.00'], [$first->refresh()->status, (string) $first->amount_paid]);

        $payment = Transaction::query()->ownedBy($user)->where('type', 'obligation_out')->sole();
        $this->actingAs($user)->delete('/my/transactions/'.$payment->reference)->assertRedirect();
        $this->assertSame(['due', '0.00'], [$first->refresh()->status, (string) $first->amount_paid]);
        $this->assertSame('12000.00', (string) $emi->refresh()->outstanding_principal);
        $this->assertSame(0, EmiLedger::figures($emi)['paid_installments']);
    }

    public function test_screens_render_and_nobody_else_can_reach_a_plan(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '100000.00');
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '12000', 'interest_rate_annual' => '12',
            'tenure_months' => 12, 'first_due_date' => '2026-06-05', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$savings->id,
        ]);
        $this->actingAs($user)->get('/my/emi')->assertOk()->assertSee($emi->reference);
        $this->actingAs($user)->get('/my/emi/'.$emi->reference)->assertOk()->assertSee('Pay an installment')->assertSee('Schedule');
        $this->actingAs($user)->get('/my/emi/create')->assertOk();
        $this->actingAs($user)->getJson('/my/emi/calculate?principal=500000&interest_rate_annual=9&tenure_months=60')->assertOk()->assertJson(['emi' => '10379.18']);

        $installment = $this->installment($emi, 1);
        foreach ($this->others() as $other) {
            $this->flushSession();
            $this->actingAs($other);
            $this->get('/my/emi/'.$emi->reference)->assertNotFound();
            $this->post('/my/emi/'.$emi->reference.'/payments', ['installment' => $installment->id, 'amount' => '1', 'occurred_at' => '2026-05-20T10:00', 'holding' => 'account:'.$savings->id])->assertNotFound();
            $this->post('/my/emi/'.$emi->reference.'/foreclosure', ['occurred_at' => '2026-05-20T10:00', 'holding' => 'account:'.$savings->id])->assertNotFound();
            $this->get('/my/emi')->assertOk()->assertDontSee($emi->reference);
        }
        $this->assertSame(1, $this->transactionCount($user));
    }
}
