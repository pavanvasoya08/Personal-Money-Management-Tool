<?php

namespace Tests\Feature\Review;

use App\Models\Tag;
use App\Models\Transaction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * The owner-approved product review changes: labels, prefilled card payments, the header quick add, tags,
 * running balance, CSV import with per-row confirmation, the dashboard first steps and this month, the Reports
 * hub, the effect line, the card due date and the new Help guides. Fictional figures only.
 */
class ProductReviewTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_type_filter_labels_quick_add_and_pay_bill_prefill(): void
    {
        $user = $this->makeUser();
        $bank = $this->bankAccount($user);
        $card = $this->creditCard($user);
        $this->actingAs($user)->get('/my/transactions')->assertOk()->assertSee('Loan / EMI out')->assertDontSee('Obligation_out');
        $this->get('/my/transactions')->assertSee('aria-label="Add a transaction"', false)->assertSee('type=income', false);

        $this->get('/my/cards/'.$card->reference)->assertOk()->assertSee('to=card%3A'.$card->id, false);
        $this->get('/my/transactions/create?type=transfer&to=card:'.$card->id)->assertOk()
            ->assertSee('value="card:'.$card->id.'" selected', false);
        $this->get('/my/transactions/create?type=transfer&to=bad-value')->assertOk();
        $this->assertNotNull($bank);
    }

    public function test_tags_are_saved_shown_filtered_managed_and_never_change_totals(): void
    {
        $user = $this->makeUser();
        $bank = $this->bankAccount($user, '1000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $this->actingAs($user)->post('/my/transactions', ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '100.00',
            'holding' => 'account:'.$bank->id, 'category_id' => $food->id, 'tags' => 'Trip, office'])->assertRedirect('/my/transactions/TXN-000001');
        $this->record($user, 'expense', '50.00', $bank, $food, '2026-05-11T10:30');

        $this->get('/my/transactions/TXN-000001')->assertOk()->assertSee('Trip')->assertSee('office');
        $this->get('/my/transactions?tag=trip')->assertOk()->assertSee('TXN-000001')->assertDontSee('TXN-000002')->assertSee('Showing only:');
        $this->assertSame('850.00', $this->balanceOf($bank));

        $tag = Tag::query()->ownedBy($user)->where('name', 'Trip')->sole();
        $this->get('/my/tags')->assertOk()->assertSee('Trip')->assertSee('office');
        $this->put('/my/tags/'.$tag->id, ['name' => 'office'])->assertSessionHasErrors('name');
        $this->put('/my/tags/'.$tag->id, ['name' => 'Trips'])->assertRedirect();
        $this->delete('/my/tags/'.$tag->id)->assertRedirect();
        $this->get('/my/transactions/TXN-000001')->assertDontSee('Trips');
        $this->post('/my/tags/'.$tag->id.'/restore')->assertRedirect();
        $this->get('/my/transactions/TXN-000001')->assertSee('Trips');

        $other = $this->makeUser();
        $this->actingAs($other)->put('/my/tags/'.$tag->id, ['name' => 'Mine'])->assertNotFound();
        $this->get('/my/tags')->assertOk()->assertDontSee('Trips');
    }

    public function test_running_balance_shows_for_one_account_and_matches_the_balance(): void
    {
        $user = $this->makeUser();
        $bank = $this->bankAccount($user, '1000.00');
        $cash = $this->cash($user);
        $this->record($user, 'income', '500.00', $bank, null, '2026-05-01T09:00');
        $this->record($user, 'expense', '200.00', $bank, null, '2026-05-02T09:00');
        $this->record($user, 'transfer', '100.00', [$bank, $cash], when: '2026-05-03T09:00');
        $this->record($user, 'expense', '999.00', $bank, null, '2026-05-04T09:00', 'pending');

        $page = $this->actingAs($user)->get('/my/transactions?holding=account:'.$bank->id)->assertOk()->assertSee('Balance after');
        $page->assertSeeInOrder(['TXN-000004', '₹1,200.00', 'TXN-000003', '₹1,200.00', 'TXN-000002', '₹1,300.00', 'TXN-000001', '₹1,500.00']);
        $this->assertSame('1200.00', $this->balanceOf($bank));
        $this->get('/my/transactions?holding=account:'.$bank->id.'&type=expense')->assertOk()->assertDontSee('Balance after');
    }

    public function test_csv_import_saves_only_ticked_rows_through_the_normal_rules(): void
    {
        $user = $this->makeUser();
        $bank = $this->bankAccount($user, '1000.00');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $pay = $this->category($user, 'income', 'Fixture Pay');
        $this->record($user, 'expense', '300.00', $bank, $food, '2026-05-05T12:00');
        $csv = "Date,Narration,Amount\n01/05/2026,Fixture Grocer,-450.00\n02/05/2026,Fixture Salary,\"80,000.00\"\n05/05/2026,Fixture Same,-300.00\n31/02/2026,Bad date,-1.00\n03/05/2026,Not ticked,-10.00\n";

        $this->actingAs($user)->post('/my/transactions/import', ['holding' => 'account:'.$bank->id, 'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)])
            ->assertRedirect('/my/transactions/import/columns');
        $this->get('/my/transactions/import/columns')->assertOk()->assertSee('Fixture Grocer');
        $this->post('/my/transactions/import/columns', ['date_col' => 0, 'date_format' => 'd/m/Y', 'description_col' => 1, 'amount_mode' => 'signed', 'amount_col' => 2, 'out_sign' => 'negative'])
            ->assertRedirect('/my/transactions/import/review');
        $this->get('/my/transactions/import/review')->assertOk()->assertSee('Looks like an entry you already have')->assertSee('The date could not be read');
        $this->assertSame(1, Transaction::query()->ownedBy($user)->count(), 'Nothing is saved before the user ticks rows.');

        $this->post('/my/transactions/import/review', ['default_expense' => $food->id, 'default_income' => $pay->id, 'rows' => [
            0 => ['import' => '1'], 1 => ['import' => '1'], 2 => ['import' => '1'], 3 => ['import' => '1'],
        ]])->assertRedirect();
        $this->assertSame(3, Transaction::query()->ownedBy($user)->count(), 'Grocer and salary saved; the duplicate needs its own tick; bad and unticked rows skipped.');
        $this->assertSame('80250.00', $this->balanceOf($bank));
        $this->get('/my/transactions/import/review')->assertRedirect('/my/transactions/import');

        $other = $this->makeUser();
        $theirs = $this->bankAccount($other);
        $this->actingAs($user)->post('/my/transactions/import', ['holding' => 'account:'.$theirs->id, 'file' => UploadedFile::fake()->createWithContent('s.csv', $csv)])
            ->assertSessionHasErrors('holding');
    }

    public function test_dashboard_first_steps_this_month_and_the_reports_hub(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->get('/my/dashboard')->assertOk()->assertSee('Start here')->assertSee('Add a bank or cash account');
        $bank = $this->bankAccount($user, '1000.00', now('Asia/Kolkata')->startOfMonth()->toDateString());
        $this->record($user, 'income', '700.00', $bank, null, now('Asia/Kolkata')->format('Y-m-d\TH:i'));
        $this->get('/my/dashboard')->assertOk()->assertDontSee('Start here')->assertSee('This month')->assertSee(now('Asia/Kolkata')->format('F Y'))->assertSee('Money in')->assertSee('₹700.00');

        $this->get('/my/analytics')->assertOk()->assertSee('aria-label="Reports"', false)->assertSee('Month-to-month');
        $this->get('/my/transactions/TXN-000001')->assertOk()->assertSee('Added ₹700.00 to');
    }

    public function test_card_due_date_and_new_help_guides(): void
    {
        $user = $this->makeUser();
        $card = $this->creditCard($user);
        DB::table('cards')->where('id', $card->id)->update(['payment_due_day' => 5]);
        $this->actingAs($user)->get('/my/cards/'.$card->reference)->assertOk()->assertSee('Next payment due');

        Artisan::call('pmm:help-guides');
        $this->get('/help/glossary')->assertOk()->assertSee('Receivable');
        $this->get('/help/first-steps')->assertOk();
        // The page-header Help button is gone (owner-approved design canvas); guides open from Help & Guides.
        $this->get('/my/calendar')->assertOk()->assertDontSee('/help/financial-calendar', false);
    }
}
