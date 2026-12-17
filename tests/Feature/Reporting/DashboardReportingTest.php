<?php

namespace Tests\Feature\Reporting;

use App\Models\Emi;
use App\Models\EmiInstallment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Services\Finance\AccountManager;
use App\Services\Finance\PeriodTotals;
use App\Services\Obligations\EmiManager;
use App\Services\Obligations\LoanManager;
use App\Services\Reporting\FinancialCalendar;
use App\Services\Reporting\LifetimeFigures;
use App\Services\Reporting\NetWorth;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;
use Tests\Feature\Obligations\ObligationTestHelpers;

/**
 * Phase 10: the dashboard, net worth and the financial calendar (Financial Calculation Rules, "Net worth" and
 * "Dashboard lifetime figures"). Every figure comes from the shared reporting services and only from the
 * signed-in user's own records. Fictional fixtures only.
 */
class DashboardReportingTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new \DateTimeImmutable('2026-06-15 06:00:00', new \DateTimeZone('UTC')));
    }

    /**
     * The rules example (T-34): savings ₹91,800 + cash ₹10,000 + lent ₹12,000 = assets ₹1,13,800; card ₹3,000 +
     * EMI principal ₹4,93,370.82 = liabilities ₹4,96,370.82; net worth −₹3,82,570.82. The EMI was paid into an
     * account kept out of net worth, so only its debt shows.
     *
     * @return array{0: User, 1: Emi}
     */
    private function rulesExample(): array
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '103800.00');
        $this->cash($user, '10000.00');
        $this->creditCard($user, '3000.00');
        $loanAccount = app(AccountManager::class)->create($user, [
            'account_type' => 'bank', 'name' => 'Fixture Loan Account', 'bank_institution_id' => $savings->bank_institution_id, 'bank_account_subtype' => 'current',
            'opening_balance' => '0', 'opening_balance_date' => '2026-04-01', 'include_in_net_worth' => false,
        ]);
        app(LoanManager::class)->create($user, [
            'direction' => 'lent', 'contact_id' => $this->contact($user)->id, 'principal' => '12000', 'account' => 'account:'.$savings->id,
            'occurred_at' => '2026-05-02T10:00', 'interest_type' => 'none', 'due_date' => '2026-06-25',
        ]);
        $emi = app(EmiManager::class)->create($user, [
            'name' => 'Fixture Home Loan', 'source' => 'bank_loan', 'disbursement_mode' => 'to_account', 'principal' => '500000',
            'interest_rate_annual' => '9', 'tenure_months' => 60, 'first_due_date' => '2026-06-05', 'occurred_at' => '2026-05-05T10:00', 'account' => 'account:'.$loanAccount->id,
        ]);
        $first = EmiInstallment::query()->where('emi_id', $emi->id)->where('installment_no', 1)->sole();
        app(EmiManager::class)->payInstallment($user, $emi, $first, ['amount' => '10379.18', 'occurred_at' => '2026-06-05T10:00', 'holding' => 'account:'.$loanAccount->id]);

        return [$user, $emi];
    }

    public function test_net_worth_follows_the_rules_example(): void
    {
        [$user] = $this->rulesExample();
        $worth = app(NetWorth::class)->for($user);

        $this->assertSame(['113800.00', '496370.82', '-382570.82'], [$worth['assets'], $worth['liabilities'], $worth['net_worth']]);
        $this->assertSame(
            ['bank' => '91800.00', 'cash' => '10000.00', 'prepaid' => '0.00', 'card_credit' => '0.00', 'receivables' => '12000.00', 'card_outstanding' => '3000.00', 'payables' => '0.00', 'emi' => '493370.82'],
            array_map(fn ($g) => $g['total'], $worth['groups']),
        );
        $this->assertSame(['Fixture Loan Account'], array_column($worth['excluded'], 'name'), 'An account set not to count is listed apart.');

        $this->actingAs($user)->get('/my/net-worth')->assertOk()
            ->assertSee('Net Worth (Tracked Accounts)')->assertSee("\u{2212}₹3,82,570.82")->assertSee('₹4,93,370.82')->assertSee('Fixture Loan Account');
        $this->get('/my/dashboard')->assertOk()->assertSee("\u{2212}₹3,82,570.82")->assertSee('Fixture Home Loan');
    }

    public function test_card_emi_closed_accounts_prepaid_cards_and_written_off_loans(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '5000.00');
        $card = $this->creditCard($user, '0.00', '200000.00');
        $inCredit = $this->creditCard($user, '-200.00');
        $this->prepaidCard($user, '750.00');
        $this->record($user, 'expense', '12000.00', $card, null, '2026-06-01T10:00');
        app(EmiManager::class)->create($user, [
            'name' => 'Fixture Phone', 'source' => 'card_emi', 'card_id' => $card->id, 'principal' => '12000', 'interest_rate_annual' => '12',
            'tenure_months' => 6, 'first_due_date' => '2026-07-05',
        ]);
        $worth = app(NetWorth::class)->for($user);

        $this->assertSame('0.00', $worth['groups']['emi']['total'], 'A card EMI adds nothing: the card outstanding holds that debt.');
        $this->assertSame('12000.00', $worth['groups']['card_outstanding']['total']);
        $this->assertSame('200.00', $worth['groups']['card_credit']['total'], 'A card in credit is an asset.');
        $this->assertSame('750.00', $worth['groups']['prepaid']['total']);
        $this->assertSame([$inCredit->reference], array_column($worth['groups']['card_credit']['lines'], 'reference'));
        $this->assertSame('-6050.00', $worth['net_worth'], '5,000 + 200 + 750 − 12,000.');

        // Closing an account never changes net worth; moving it to the Recycle Bin removes it.
        $before = $worth['net_worth'];
        DB::table('accounts')->where('id', $savings->id)->update(['status' => 'closed']);
        $this->assertSame($before, app(NetWorth::class)->for($user)['net_worth']);
        DB::table('accounts')->where('id', $savings->id)->update(['deleted_at' => now('UTC')]);
        $this->assertSame(Money::subtract($before, '5000.00'), app(NetWorth::class)->for($user)['net_worth']);
    }

    public function test_lifetime_figures_payment_methods_and_months_all_agree(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '50000.00');
        [$upi, $cardMethod] = PaymentMethod::query()->where('is_active', true)->orderBy('name')->limit(2)->get()->all();
        $method = fn ($t, PaymentMethod $m) => DB::table('transactions')->where('id', $t->id)->update(['payment_method_id' => $m->id]);

        $this->record($user, 'income', '40000', $savings, when: '2026-04-30T23:30'); // 30 Apr local
        $groceries = $this->record($user, 'expense', '1200', $savings, when: '2026-05-10T10:30');
        $method($groceries, $upi);
        $fuel = $this->record($user, 'expense', '800', $savings, when: '2026-06-02T09:00');
        $method($fuel, $cardMethod);
        $this->record($user, 'expense', '300', $savings, when: '2026-06-03T09:00'); // no method
        $this->refund($user, $groceries, '200', when: '2026-06-04T10:00'); // counts under the expense's method
        $this->record($user, 'expense', '999', $savings, when: '2026-06-05T09:00', status: 'pending'); // never counts

        $life = app(LifetimeFigures::class)->for($user);
        $this->assertSame(['2026-04-30', '40000.00', '2100.00', '37900.00'], [$life['first_date'], $life['income'], $life['expense'], $life['savings']]);
        $this->assertSame(app(PeriodTotals::class)->forPeriod($user, '2026-04-01', '2026-06-30')['expense'], $life['expense']);

        $byMethod = array_column($life['payment_methods'], 'amount', 'name');
        $expected = [$cardMethod->name => '800.00', $upi->name => '1000.00', 'Not recorded' => '300.00'];
        $actual = array_intersect_key($byMethod, $expected);
        ksort($expected);
        ksort($actual);
        $this->assertSame($expected, $actual, 'Order on screen is largest first; the figures are compared by name.');
        $this->assertSame($life['expense'], array_reduce($life['payment_methods'], fn ($s, $m) => Money::add($s, $m['amount']), '0.00'), 'The breakdown adds up to net expense.');

        $trend = app(LifetimeFigures::class)->trend($user, 'month');
        $this->assertSame(['Apr 2026', 'May 2026', 'Jun 2026'], array_column($trend['buckets'], 'label'));
        $this->assertSame(['0.00', '1200.00', '900.00'], array_column($trend['buckets'], 'expense'));
        $this->assertSame(['FY 2026-27'], array_column(app(LifetimeFigures::class)->trend($user, 'fy')['buckets'], 'label'));
        $this->assertSame(['2026'], array_column(app(LifetimeFigures::class)->trend($user, 'year')['buckets'], 'label'));

        // The dashboard follows the owner-approved design canvas: the lifetime sections are no longer shown there
        // (the figures stay in the shared service, used by the Annual review).
        $this->actingAs($user)->get('/my/dashboard')->assertOk()
            ->assertDontSee('Lifetime income')->assertDontSee('Expenses by payment method')->assertDontSee('By calendar year');
    }

    public function test_the_lifetime_obligation_totals(): void
    {
        [$user] = $this->rulesExample();
        $life = app(LifetimeFigures::class)->for($user);

        $this->assertSame(['12000.00', '0.00', '10379.18', '3750.00'], [$life['lending'], $life['borrowing'], $life['emi_paid'], $life['interest_paid']]);
        $this->assertSame('3750.00', $life['expense'], 'Only the interest part of the installment is an expense.');
    }

    public function test_the_calendar_shows_transactions_and_dates_to_watch(): void
    {
        [$user] = $this->rulesExample();
        $cal = app(FinancialCalendar::class)->for($user, '2026-06');

        $this->assertSame([['emi', 'Fixture Home Loan #1', 'done']], array_map(fn ($e) => [$e['kind'], $e['title'], $e['state']], $cal['days']['2026-06-05']['events']));
        $this->assertCount(1, $cal['days']['2026-06-05']['transactions']);
        $this->assertSame('3750.00', $cal['days']['2026-06-05']['totals']['expense']);
        $this->assertSame([['loan', 'due']], array_map(fn ($e) => [$e['kind'], $e['state']], $cal['days']['2026-06-25']['events']));
        $this->assertSame('3750.00', $cal['totals']['expense'], 'Month totals come from the same rules.');

        $july = app(FinancialCalendar::class)->for($user, '2026-07');
        $this->assertSame('due', $july['days']['2026-07-05']['events'][0]['state']);

        $this->actingAs($user)->get('/my/calendar?month=2026-06&day=2026-06-05')->assertOk()->assertSee('Fixture Home Loan #1')->assertSee('June 2026');
        $this->get('/my/calendar?month=not-a-month')->assertOk()->assertSee('June 2026');
    }

    public function test_nobody_else_sees_these_figures(): void
    {
        [$owner] = $this->rulesExample();

        foreach ($this->others() as $type => $other) {
            $this->flushSession();
            $this->actingAs($other);
            foreach (['/my/dashboard', '/my/net-worth', '/my/calendar?month=2026-06&day=2026-06-05'] as $url) {
                $response = $this->get($url);
                $this->assertContains($response->getStatusCode(), [200, 403], "{$type} {$url}");
                $response->assertDontSee('Fixture Home Loan')->assertDontSee('3,82,570.82')->assertDontSee('Fixture Loan Account');
            }
            $this->assertSame('0.00', app(NetWorth::class)->for($other)['net_worth'], "{$type} has a workspace of their own (N-2).");
        }
        $this->assertSame('-382570.82', app(NetWorth::class)->for($owner)['net_worth']);
    }
}
