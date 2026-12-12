<?php

namespace Tests\Feature\Finance;

use App\Enums\UserType;
use App\Models\Account;
use App\Models\BankInstitution;
use App\Models\Card;
use App\Models\Category;
use App\Models\Contact;
use App\Services\Accounts\AccountProvisioner;
use App\Services\Finance\CategoryManager;
use App\Services\Finance\FinanceRuleViolation;
use App\Services\Finance\SystemCategories;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/** Banks, accounts, cards, payees and payers, categories: entry rules, references and dependency rules. */
class MasterRecordsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_banks_and_accounts_are_created_through_the_screens(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/accounts/banks', ['name' => 'Fixture Bank', 'ifsc_code' => 'abcd0123456'])->assertRedirect('/my/accounts/banks');
        $bank = BankInstitution::query()->ownedBy($user)->sole();
        $this->assertSame('BNK-000001', $bank->reference);
        $this->assertSame('ABCD0123456', $bank->ifsc_code);
        $this->actingAs($user)->post('/my/accounts/banks', ['name' => 'Fixture Bank'])->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/my/accounts/banks', ['name' => 'Other', 'ifsc_code' => 'BAD'])->assertSessionHasErrors('ifsc_code');

        $this->actingAs($user)->post('/my/accounts', [
            'account_type' => 'bank', 'name' => 'Fixture Savings', 'bank_institution_id' => $bank->id, 'bank_account_subtype' => 'savings',
            'account_number_last4' => '4321', 'opening_balance' => '1,00,000.00', 'opening_balance_date' => '2026-04-01', 'include_in_net_worth' => '1',
        ])->assertRedirect('/my/accounts/ACC-000001');
        $account = Account::query()->ownedBy($user)->sole();
        $this->assertSame('100000.00', (string) $account->current_balance);
        $this->assertSame('4321', $account->account_number_last4);

        $this->actingAs($user)->get('/my/accounts')->assertOk()->assertSee('Fixture Savings')->assertSee('₹1,00,000.00');
        $this->actingAs($user)->get('/my/accounts/ACC-000001')->assertOk()->assertSee('•••• 4321');
        $this->actingAs($user)->get('/my/accounts/banks')->assertOk()->assertSee('BNK-000001');
    }

    public function test_full_account_and_card_numbers_are_never_accepted(): void
    {
        $user = $this->makeUser();
        $bank = $this->bank($user);
        $this->actingAs($user)->post('/my/accounts', ['account_type' => 'bank', 'name' => 'X', 'bank_institution_id' => $bank->id, 'bank_account_subtype' => 'savings',
            'account_number_last4' => '123456789012', 'opening_balance' => '0', 'opening_balance_date' => '2026-04-01'])->assertSessionHasErrors('account_number_last4');
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'credit', 'name' => 'X', 'card_last4' => '4111111111111111', 'opening_outstanding' => '0', 'opening_outstanding_date' => '2026-04-01'])
            ->assertSessionHasErrors('card_last4');
        $this->assertSame(0, DB::table('accounts')->count() + DB::table('cards')->count());
        foreach (['cvv', 'pin', 'expiry', 'card_number', 'account_number', 'password'] as $column) {
            $this->assertFalse(Schema::hasColumn('cards', $column), $column);
            $this->assertFalse(Schema::hasColumn('accounts', $column), $column);
        }
    }

    public function test_a_bank_account_needs_one_of_your_banks_and_a_debit_card_its_bank_account(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $foreignBank = $this->bank($other);
        $this->actingAs($user)->post('/my/accounts', ['account_type' => 'bank', 'name' => 'X', 'bank_institution_id' => $foreignBank->id, 'bank_account_subtype' => 'savings',
            'opening_balance' => '0', 'opening_balance_date' => '2026-04-01'])->assertSessionHasErrors('bank_institution_id');

        $cash = $this->cash($user);
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'debit', 'name' => 'X', 'linked_account_id' => $cash->id])->assertSessionHasErrors('linked_account_id');
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'debit', 'name' => 'X'])->assertSessionHasErrors('linked_account_id');
        $this->assertSame(0, Card::query()->ownedBy($user)->count());
    }

    public function test_cards_are_created_with_their_figures(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'credit', 'name' => 'Fixture Credit', 'network' => 'rupay', 'card_last4' => '0042', 'credit_limit' => '1,50,000',
            'opening_outstanding' => '12,500.00', 'opening_outstanding_date' => '2026-04-01', 'statement_day' => '5', 'payment_due_day' => '25'])->assertRedirect('/my/cards/CRD-000001');
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'prepaid', 'name' => 'Fixture Prepaid', 'opening_available' => '750', 'opening_outstanding_date' => '2026-04-01'])->assertRedirect();
        $this->actingAs($user)->post('/my/cards', ['card_type' => 'credit', 'name' => 'Bad day', 'opening_outstanding' => '0', 'opening_outstanding_date' => '2026-04-01', 'statement_day' => '32'])->assertSessionHasErrors('statement_day');

        $credit = Card::query()->ownedBy($user)->where('card_type', 'credit')->sole();
        $this->assertSame('12500.00', (string) $credit->current_outstanding);
        $this->assertSame('-750.00', (string) Card::query()->ownedBy($user)->where('card_type', 'prepaid')->sole()->current_outstanding);
        $this->actingAs($user)->get('/my/cards')->assertOk()->assertSee('Fixture Credit')->assertSee('₹1,37,500.00')->assertSee('₹750.00');
    }

    public function test_records_in_use_cannot_be_deleted_and_close_or_archive_is_offered(): void
    {
        $user = $this->makeUser();
        $bank = $this->bank($user);
        $a = $this->bankAccount($user, bank: $bank);
        $card = $this->creditCard($user);
        $food = $this->category($user);
        $this->record($user, 'expense', '10.00', $a, $food);
        $this->record($user, 'expense', '10.00', $card, $food);

        $this->actingAs($user)->delete('/my/accounts/banks/'.$bank->reference)->assertSessionHasErrors('record');
        $this->actingAs($user)->delete('/my/accounts/'.$a->reference)->assertSessionHasErrors(['record' => 'This account is still used by 1 transaction. Close the account instead to keep its history.']);
        $this->actingAs($user)->delete('/my/cards/'.$card->reference)->assertSessionHasErrors('record');
        $this->actingAs($user)->delete('/my/categories/'.$food->id)->assertSessionHasErrors('record');
        $this->assertSame(0, Account::onlyTrashed()->count() + Card::onlyTrashed()->count() + Category::onlyTrashed()->count() + BankInstitution::onlyTrashed()->count());
    }

    public function test_permanent_delete_is_blocked_while_deleted_records_still_use_it(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user);
        $t = $this->record($user, 'expense', '10.00', $a);
        app(TransactionManager::class)->delete($user, $t);

        $this->actingAs($user)->delete('/my/accounts/'.$a->reference)->assertRedirect('/my/accounts');
        $this->actingAs($user)->delete('/my/accounts/'.$a->reference.'/permanent')->assertSessionHasErrors('record');
        $this->assertSoftDeleted('accounts', ['id' => $a->id]);

        $this->actingAs($user)->post('/my/accounts/'.$a->reference.'/restore')->assertRedirect('/my/accounts/'.$a->reference);
        $this->assertNotSoftDeleted('accounts', ['id' => $a->id]);
    }

    public function test_contacts_can_be_binned_while_transactions_name_them(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/contacts', ['name' => 'Fixture Grocer', 'contact_type' => 'organization', 'email' => 'Grocer@Example.test'])->assertRedirect('/my/contacts');
        $contact = Contact::query()->ownedBy($user)->sole();
        $this->assertSame('CON-000001', $contact->reference);
        $this->assertSame('grocer@example.test', $contact->email);

        $a = $this->cash($user, '100.00');
        $t = app(TransactionManager::class)->create($user, ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:00', 'amount' => '5',
            'holding' => 'account:'.$a->id, 'category_id' => $this->category($user)->id, 'contact_id' => $contact->id]);

        $this->actingAs($user)->delete('/my/contacts/'.$contact->reference)->assertRedirect('/my/contacts');
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
        $this->actingAs($user)->get('/my/transactions/'.$t->reference)->assertOk()->assertSee('Fixture Grocer (deleted)');
        $this->actingAs($user)->delete('/my/contacts/'.$contact->reference.'/permanent')->assertSessionHasErrors('record');

        // A binned contact cannot be chosen for a new entry.
        $this->actingAs($user)->post('/my/transactions', ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-11T10:00', 'amount' => '5',
            'holding' => 'account:'.$a->id, 'category_id' => $t->category_id, 'contact_id' => $contact->id])->assertSessionHasErrors('contact_id');
    }

    public function test_categories_have_one_level_of_subcategories_of_the_same_kind(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->post('/my/categories', ['name' => 'Fixture Food', 'kind' => 'expense'])->assertRedirect();
        $food = Category::query()->ownedBy($user)->sole();
        $this->actingAs($user)->post('/my/categories', ['name' => 'Fixture Dining', 'kind' => 'expense', 'parent_id' => $food->id, 'color_token' => 'expense', 'icon' => 'icon-coffee'])->assertRedirect();
        $dining = Category::query()->ownedBy($user)->where('name', 'Fixture Dining')->sole();
        $this->assertSame($food->id, $dining->parent_id);

        $this->actingAs($user)->post('/my/categories', ['name' => 'Too deep', 'kind' => 'expense', 'parent_id' => $dining->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($user)->post('/my/categories', ['name' => 'Wrong kind', 'kind' => 'income', 'parent_id' => $food->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($user)->post('/my/categories', ['name' => 'Fixture Food', 'kind' => 'expense'])->assertSessionHasErrors('name');
        $this->actingAs($user)->post('/my/categories', ['name' => 'Fixture Food', 'kind' => 'income'])->assertRedirect(); // another kind is fine
        $this->actingAs($user)->post('/my/categories', ['name' => 'Hex', 'kind' => 'expense', 'color_token' => '#ff0000'])->assertSessionHasErrors('color_token');

        // Archiving a parent archives its subcategories; archived ones stay on old entries.
        $this->actingAs($user)->post('/my/categories/'.$food->id.'/archive')->assertRedirect();
        $this->assertTrue($dining->refresh()->is_archived);
        $this->actingAs($user)->get('/my/categories')->assertOk()->assertDontSee('Fixture Dining');
        $this->actingAs($user)->get('/my/categories?archived=1')->assertOk()->assertSee('Fixture Dining');
    }

    public function test_system_categories_are_created_once_and_can_only_be_renamed(): void
    {
        $user = $this->makeUser();
        $this->assertSame(5, app(SystemCategories::class)->ensureFor($user));
        $this->assertSame(0, app(SystemCategories::class)->ensureFor($user));
        $interest = Category::query()->ownedBy($user)->where('system_key', 'interest_paid')->sole();

        $this->actingAs($user)->put('/my/categories/'.$interest->id, ['name' => 'Fixture Interest', 'kind' => 'income', 'parent_id' => null])->assertRedirect();
        $interest->refresh();
        $this->assertSame('Fixture Interest', $interest->name);
        $this->assertSame('expense', $interest->kind, 'The kind of a system category never changes.');

        $this->actingAs($user)->post('/my/categories/'.$interest->id.'/archive')->assertSessionHasErrors('record');
        $this->actingAs($user)->delete('/my/categories/'.$interest->id)->assertSessionHasErrors('record');
        $this->expectException(FinanceRuleViolation::class);
        app(CategoryManager::class)->setArchived($user, $interest, true);
    }

    public function test_the_backfill_command_gives_existing_accounts_their_system_categories(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        app(SystemCategories::class)->ensureFor($a);
        Category::query()->ownedBy($a)->where('system_key', 'loan_fees')->update(['name' => 'Fixture renamed']);

        $this->artisan('pmm:ensure-system-categories')->assertSuccessful();
        $this->assertSame(5, Category::query()->ownedBy($b)->whereNotNull('system_key')->count());
        $this->assertSame(5, Category::query()->ownedBy($a)->whereNotNull('system_key')->count());
        $this->assertSame('Fixture renamed', Category::query()->ownedBy($a)->where('system_key', 'loan_fees')->value('name'));
    }

    public function test_new_accounts_get_the_system_categories(): void
    {
        $super = $this->makeUser('super_admin');
        $user = app(AccountProvisioner::class)->create($super, UserType::Regular, ['full_name' => 'Fixture Person', 'email' => 'fixture.person@example.test'], sendWelcome: false);
        $this->assertEqualsCanonicalizing(array_keys(SystemCategories::KEYS), Category::query()->ownedBy($user)->pluck('system_key')->all());
    }
}
