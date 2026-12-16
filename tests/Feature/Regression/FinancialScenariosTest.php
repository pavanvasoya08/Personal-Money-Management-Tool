<?php

namespace Tests\Feature\Regression;

use App\Models\Export;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Exports\Exporter;
use App\Services\Exports\ReportDocuments;
use App\Services\Finance\CategoryTotals;
use App\Services\Finance\PeriodTotals;
use App\Services\Finance\TransactionManager;
use App\Services\Reporting\NetWorth;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Phase 15 financial regression scenarios A–T: end-to-end checks that the balances, totals, net worth, exports,
 * search and security rules agree with each other after the usual sequences of actions. Fictional figures only,
 * in the isolated test database (never pmm_development).
 */
class FinancialScenariosTest extends DatabaseTestCase
{
    use FinanceFixtures;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->makeUser();
    }

    /** May 2026 totals for the fixture user. */
    private function may(): array
    {
        return app(PeriodTotals::class)->forPeriod($this->user, '2026-05-01', '2026-05-31');
    }

    public function test_a_opening_balance_income_expense_and_transfer_follow_the_formula(): void
    {
        $bank = $this->bankAccount($this->user, '10000.00');
        $cash = $this->cash($this->user, '250.00');
        $this->record($this->user, 'income', '50000.00', $bank);
        $this->record($this->user, 'expense', '1234.56', $bank);
        $this->record($this->user, 'transfer', '2000.00', [$bank, $cash]);

        $this->assertSame('56765.44', $this->balanceOf($bank));
        $this->assertSame('2250.00', $this->balanceOf($cash));
    }

    public function test_b_pending_counts_only_once_completed(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $t = $this->record($this->user, 'expense', '300.00', $bank, status: 'pending');
        $this->assertSame(['1000.00', '0.00', 1], [$this->balanceOf($bank), $this->may()['expense'], $this->may()['pending']]);

        app(TransactionManager::class)->update($this->user, $t->refresh(), ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '300.00',
            'holding' => 'account:'.$bank->id, 'category_id' => $t->category_id]);
        $this->assertSame(['700.00', '300.00', 0], [$this->balanceOf($bank), $this->may()['expense'], $this->may()['pending']]);
    }

    public function test_c_failed_and_cancelled_entries_never_move_money(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $this->record($this->user, 'expense', '400.00', $bank, status: 'failed');
        $this->record($this->user, 'income', '900.00', $bank, status: 'cancelled');
        $this->assertSame(['1000.00', '0.00', '0.00'], [$this->balanceOf($bank), $this->may()['expense'], $this->may()['income']]);
    }

    public function test_d_editing_an_amount_reverses_the_old_effect_first(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $t = $this->record($this->user, 'expense', '100.00', $bank);
        app(TransactionManager::class)->update($this->user, $t->refresh(), ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '250.00',
            'holding' => 'account:'.$bank->id, 'category_id' => $t->category_id]);
        $this->assertSame(['750.00', '250.00'], [$this->balanceOf($bank), $this->may()['expense']]);
    }

    public function test_e_changing_an_expense_into_a_transfer_moves_both_places_and_leaves_expense(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $cash = $this->cash($this->user, '0.00');
        $t = $this->record($this->user, 'expense', '200.00', $bank);
        app(TransactionManager::class)->update($this->user, $t->refresh(), ['type' => 'transfer', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '200.00',
            'from' => 'account:'.$bank->id, 'to' => 'account:'.$cash->id]);
        $this->assertSame(['800.00', '200.00', '0.00'], [$this->balanceOf($bank), $this->balanceOf($cash), $this->may()['expense']]);
    }

    public function test_f_recycle_bin_delete_and_restore_reverse_and_reapply(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $t = $this->record($this->user, 'expense', '150.00', $bank);
        app(TransactionManager::class)->delete($this->user, $t->refresh());
        $this->assertSame(['1000.00', '0.00'], [$this->balanceOf($bank), $this->may()['expense']]);
        app(TransactionManager::class)->restore($this->user, Transaction::withTrashed()->findOrFail($t->id));
        $this->assertSame(['850.00', '150.00'], [$this->balanceOf($bank), $this->may()['expense']]);
    }

    public function test_g_credit_card_spend_and_bill_payment(): void
    {
        $bank = $this->bankAccount($this->user, '20000.00');
        $card = $this->creditCard($this->user, '0.00', '50000.00');
        $this->record($this->user, 'expense', '4500.00', $card);
        $this->assertSame('4500.00', $this->outstandingOf($card));
        $this->record($this->user, 'transfer', '3000.00', [$bank, $card], when: '2026-05-15T10:00');

        // Paying the bill is a transfer: it lowers the bank and the outstanding, and is not a second expense.
        $this->assertSame(['17000.00', '1500.00', '4500.00'], [$this->balanceOf($bank), $this->outstandingOf($card), $this->may()['expense']]);
    }

    public function test_h_a_card_refund_lowers_the_outstanding(): void
    {
        $card = $this->creditCard($this->user);
        $e = $this->record($this->user, 'expense', '1000.00', $card);
        $this->refund($this->user, $e, '400.00');
        $this->assertSame('600.00', $this->outstandingOf($card));
    }

    public function test_i_a_split_counts_once_in_totals_and_by_part_in_categories(): void
    {
        $bank = $this->bankAccount($this->user, '5000.00');
        $food = $this->category($this->user, 'expense', 'Fixture Food');
        $home = $this->category($this->user, 'expense', 'Fixture Home');
        $this->recordSplit($this->user, 'expense', '1000.00', $bank, [[$food, '600.00'], [$home, '400.00']]);

        $this->assertSame(['4000.00', '1000.00'], [$this->balanceOf($bank), $this->may()['expense']]);
        $byCategory = app(CategoryTotals::class)->forPeriod($this->user, 'expense', '2026-05-01', '2026-05-31');
        $this->assertSame(['600.00', '400.00'], [$byCategory[$food->id] ?? null, $byCategory[$home->id] ?? null]);
    }

    public function test_j_a_refund_reduces_the_month_it_arrives_in(): void
    {
        $bank = $this->bankAccount($this->user, '5000.00');
        $e = $this->record($this->user, 'expense', '800.00', $bank, when: '2026-05-10T10:00');
        $this->refund($this->user, $e, '300.00', when: '2026-06-05T10:00');

        $this->assertSame('800.00', $this->may()['expense']);
        $june = app(PeriodTotals::class)->forPeriod($this->user, '2026-06-01', '2026-06-30');
        $this->assertSame(['-300.00', '300.00'], [Money::subtract($june['expense'], $june['gross_expense']), $june['refunds']]);
        $this->assertSame('4500.00', $this->balanceOf($bank));
    }

    public function test_k_refunds_can_never_exceed_the_expense(): void
    {
        $bank = $this->bankAccount($this->user, '5000.00');
        $e = $this->record($this->user, 'expense', '500.00', $bank);
        $this->refund($this->user, $e, '450.00');
        try {
            $this->refund($this->user, $e->refresh(), '100.00');
            $this->fail('A refund above what is left was accepted.');
        } catch (\Throwable) {
            // Expected: FinanceRuleViolation or a validation error.
        }
        $this->assertSame('4950.00', $this->balanceOf($bank));
    }

    public function test_l_transfers_are_never_income_or_expense(): void
    {
        $a = $this->bankAccount($this->user, '1000.00');
        $b = $this->cash($this->user, '0.00');
        $this->record($this->user, 'transfer', '600.00', [$a, $b]);
        $this->assertSame(['0.00', '0.00'], [$this->may()['income'], $this->may()['expense']]);
    }

    public function test_m_months_start_at_local_midnight(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00');
        $this->record($this->user, 'expense', '10.00', $bank, when: '2026-05-31T23:59');
        $this->record($this->user, 'expense', '20.00', $bank, when: '2026-06-01T00:01');
        $this->assertSame('10.00', $this->may()['expense']);
        $this->assertSame('20.00', app(PeriodTotals::class)->forPeriod($this->user, '2026-06-01', '2026-06-30')['expense']);
    }

    public function test_n_net_worth_is_assets_less_liabilities(): void
    {
        $bank = $this->bankAccount($this->user, '30000.00');
        $this->cash($this->user, '1500.00');
        $card = $this->creditCard($this->user);
        $this->record($this->user, 'expense', '2500.00', $card);

        $nw = app(NetWorth::class)->for($this->user);
        $this->assertSame(['31500.00', '2500.00', '29000.00'], [$nw['assets'], $nw['liabilities'], $nw['net_worth']]);
        $this->assertSame('30000.00', $this->balanceOf($bank));
    }

    public function test_o_the_transactions_export_matches_the_filtered_list_and_the_totals(): void
    {
        $bank = $this->bankAccount($this->user, '10000.00');
        $food = $this->category($this->user, 'expense', 'Fixture Food');
        $this->record($this->user, 'expense', '120.00', $bank, $food, '2026-05-02T09:00');
        $this->record($this->user, 'expense', '80.50', $bank, $food, '2026-05-20T09:00');
        $this->record($this->user, 'income', '5000.00', $bank, null, '2026-05-25T09:00');
        $this->record($this->user, 'expense', '999.00', $bank, $food, '2026-06-02T09:00');

        $doc = app(ReportDocuments::class)->build($this->user, 'transactions', ['type' => 'expense', 'from' => '2026-05-01', 'to' => '2026-05-31']);
        $rows = $doc->sections[0]['rows'];
        $this->assertCount(2, $rows);
        $this->assertSame(['80.50', '120.00'], array_column($rows, 9), 'Newest first, the same rows as the list.');
        $this->assertSame([['Expense', $this->may()['expense']]], $doc->sections[1]['rows'], 'Export total equals PeriodTotals.');

        $this->actingAs($this->user)->get('/my/transactions?type=expense&from=2026-05-01&to=2026-05-31')->assertOk()
            ->assertSee('name="report" value="transactions"', false)->assertSee('name="type" value="expense"', false);
    }

    public function test_p_the_export_request_keeps_only_list_filters_and_stays_in_the_owners_records(): void
    {
        Queue::fake();
        Storage::fake(Exporter::DISK);
        $other = $this->makeUser();
        $theirs = $this->bankAccount($other, '100.00', name: 'Fixture Theirs');
        $this->record($other, 'expense', '77.00', $theirs);
        $bank = $this->bankAccount($this->user, '1000.00');
        $this->record($this->user, 'expense', '55.00', $bank);

        $this->actingAs($this->user)->post('/my/exports', ['report' => 'transactions', 'format' => 'csv', 'type' => 'expense', 'user_id' => $other->id, 'holding' => 'account:'.$theirs->id.'x', 'evil' => '<b>'])
            ->assertRedirect('/my/exports');
        $export = Export::query()->where('user_id', $this->user->id)->sole();
        $this->assertSame(['type' => 'expense'], $export->parameters);
        app(Exporter::class)->generate($export->id);
        $doc = app(ReportDocuments::class)->build($this->user, 'transactions', $export->refresh()->parameters);
        $this->assertSame(['55.00'], array_column($doc->sections[0]['rows'], 9));
        $this->assertSame('ready', $export->status);

        // A user holding the export key of their own records only: someone else's holding id matches nothing.
        $doc = app(ReportDocuments::class)->build($this->user, 'transactions', ['holding' => 'account:'.$theirs->id]);
        $this->assertSame([], $doc->sections[0]['rows']);
    }

    public function test_q_global_search_finds_own_records_only(): void
    {
        $bank = $this->bankAccount($this->user, '1000.00', name: 'Fixture Zebrabank');
        $t = $this->record($this->user, 'expense', '10.00', $bank);
        DB::table('transactions')->where('id', $t->id)->update(['description' => 'Zebracake bakery']);
        $gone = $this->record($this->user, 'expense', '11.00', $bank);
        DB::table('transactions')->where('id', $gone->id)->update(['description' => 'Zebracake deleted']);
        app(TransactionManager::class)->delete($this->user, $gone->refresh());
        $other = $this->makeUser();
        $o = $this->record($other, 'expense', '12.00', $this->cash($other, '100.00'));
        DB::table('transactions')->where('id', $o->id)->update(['description' => 'Zebracake someone else']);

        $this->actingAs($this->user)->get('/my/search?q=zebra')->assertOk()
            ->assertSee('Zebracake bakery')->assertSee('Fixture Zebrabank')
            ->assertDontSee('Zebracake deleted')->assertDontSee('Zebracake someone else');
        $this->get('/my/search?q='.$t->reference)->assertOk()->assertSee('Zebracake bakery');
        $this->get('/my/search?q=z')->assertOk()->assertDontSee('Zebracake');
    }

    public function test_r_money_is_exact_decimal(): void
    {
        $bank = $this->bankAccount($this->user, '0.00');
        $this->record($this->user, 'income', '0.10', $bank, when: '2026-05-01T09:00');
        $this->record($this->user, 'income', '0.20', $bank, when: '2026-05-02T09:00');
        $this->record($this->user, 'expense', '0.30', $bank, when: '2026-05-03T09:00');
        $this->assertSame(['0.00', '0.30', '0.30', '0.00'], [$this->balanceOf($bank), $this->may()['income'], $this->may()['expense'], $this->may()['net']]);
    }

    public function test_s_another_user_cannot_read_change_or_delete_a_transaction(): void
    {
        $other = $this->makeUser();
        $theirs = $this->cash($other, '500.00');
        $this->record($other, 'expense', '50.00', $theirs, when: '2026-05-01T09:00');
        $t = $this->record($other, 'expense', '60.00', $theirs, when: '2026-05-02T09:00');
        $this->cash($this->user, '0.00');

        $this->actingAs($this->user);
        $this->get('/my/transactions/'.$t->reference)->assertNotFound();
        $this->assertContains($this->put('/my/transactions/'.$t->reference, ['type' => 'expense', 'amount' => '1.00'])->status(), [403, 404]);
        $this->assertContains($this->delete('/my/transactions/'.$t->reference)->status(), [403, 404]);
        $this->assertSame(['390.00', null], [$this->balanceOf($theirs), DB::table('transactions')->where('id', $t->id)->value('deleted_at')]);
    }

    public function test_t_signed_in_pages_are_never_cached_and_sign_out_clears_site_data(): void
    {
        $this->get('/login')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');

        $page = $this->actingAs($this->user)->get('/my/transactions')->assertOk();
        $this->assertStringContainsString('no-store', (string) $page->headers->get('Cache-Control'));
        $this->assertSame('same-origin', $page->headers->get('Referrer-Policy'));

        $out = $this->post('/logout');
        $this->assertGuest();
        $this->assertSame('"cache", "storage"', $out->headers->get('Clear-Site-Data'));
    }
}
