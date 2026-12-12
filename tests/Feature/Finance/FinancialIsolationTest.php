<?php

namespace Tests\Feature\Finance;

use App\Models\BankInstitution;
use App\Models\Role;
use App\Models\Transaction;
use App\Services\Authorization\PermissionService;
use App\Services\Finance\ContactManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Every financial record is private to its owner. Another user — Regular User, Admin or the Super Admin — gets
 * "not found" for it, can never use it in their own entries, and sees none of it in lists or totals.
 */
class FinancialIsolationTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_nobody_else_can_open_change_or_delete_a_users_records(): void
    {
        $owner = $this->makeUser();
        $a = $this->bankAccount($owner, '1000.00');
        $card = $this->creditCard($owner);
        $food = $this->category($owner);
        $t = $this->record($owner, 'expense', '10.00', $a, $food);
        $contact = app(ContactManager::class)->create($owner, ['name' => 'Fixture Payee', 'contact_type' => 'person']);
        $bank = BankInstitution::query()->ownedBy($owner)->sole();

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            // A new person signs in: AuthenticateSession would otherwise sign out a session that belonged to someone else.
            $this->flushSession();
            $this->actingAs($other);
            foreach ([
                ['get', '/my/accounts/'.$a->reference], ['get', '/my/accounts/'.$a->reference.'/edit'], ['put', '/my/accounts/'.$a->reference], ['delete', '/my/accounts/'.$a->reference],
                ['get', '/my/cards/'.$card->reference], ['put', '/my/cards/'.$card->reference], ['delete', '/my/cards/'.$card->reference],
                ['get', '/my/transactions/'.$t->reference], ['get', '/my/transactions/'.$t->reference.'/edit'], ['put', '/my/transactions/'.$t->reference], ['delete', '/my/transactions/'.$t->reference],
                ['get', '/my/categories/'.$food->id.'/edit'], ['delete', '/my/categories/'.$food->id], ['post', '/my/categories/'.$food->id.'/archive'],
                ['get', '/my/contacts/'.$contact->reference.'/edit'], ['delete', '/my/contacts/'.$contact->reference],
                ['get', '/my/accounts/banks/'.$bank->reference.'/edit'], ['delete', '/my/accounts/banks/'.$bank->reference],
            ] as [$method, $uri]) {
                $this->{$method}($uri, ['name' => 'Hijack', 'amount' => '1'])->assertNotFound();
            }
            // Their own lists do not show the owner's records.
            $this->get('/my/transactions')->assertOk()->assertDontSee($t->reference);
            $this->get('/my/accounts')->assertOk()->assertDontSee('Fixture Savings');
            $this->get('/my/contacts')->assertOk()->assertDontSee('Fixture Payee');
        }

        $this->assertNotSoftDeleted('transactions', ['id' => $t->id]);
        $this->assertSame('990.00', $this->balanceOf($a));
        $this->assertSame($food->name, $food->refresh()->name);
    }

    public function test_a_user_cannot_post_into_or_reference_someone_elses_records(): void
    {
        $owner = $this->makeUser();
        $intruder = $this->makeUser();
        $victimAccount = $this->bankAccount($owner, '1000.00');
        $victimCard = $this->creditCard($owner);
        $victimCategory = $this->category($owner);
        $mine = $this->cash($intruder, '1000.00');
        $myCategory = $this->category($intruder);

        $base = ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '10'];
        $this->actingAs($intruder);
        $this->post('/my/transactions', $base + ['holding' => 'account:'.$victimAccount->id, 'category_id' => $myCategory->id])->assertSessionHasErrors('holding');
        $this->post('/my/transactions', $base + ['holding' => 'card:'.$victimCard->id, 'category_id' => $myCategory->id])->assertSessionHasErrors('holding');
        $this->post('/my/transactions', $base + ['holding' => 'account:'.$mine->id, 'category_id' => $victimCategory->id])->assertSessionHasErrors('category_id');
        $this->post('/my/transactions', ['type' => 'transfer', 'from' => 'account:'.$mine->id, 'to' => 'account:'.$victimAccount->id] + $base)->assertSessionHasErrors('to');
        // A browser-supplied owner is ignored: the record always belongs to the signed-in user.
        $this->post('/my/transactions', $base + ['holding' => 'account:'.$mine->id, 'category_id' => $myCategory->id, 'user_id' => $owner->id])->assertRedirect();

        $this->assertSame(0, Transaction::query()->ownedBy($owner)->count());
        $this->assertSame(1, Transaction::query()->ownedBy($intruder)->count());
        $this->assertSame('1000.00', $this->balanceOf($victimAccount));
        $this->assertSame('0.00', $this->outstandingOf($victimCard));
    }

    public function test_administration_never_shows_financial_activity(): void
    {
        $owner = $this->makeUser();
        $a = $this->cash($owner, '10.00');
        $this->record($owner, 'expense', '1.00', $a);

        $this->assertSame(0, DB::table('activity_logs')->where('user_id', $owner->id)->whereIn('module', ['accounts', 'transactions', 'categories', 'cards', 'contacts'])->where('is_admin_visible', 1)->count());
        $this->assertSame(0, DB::table('admin_activity_view')->where(fn ($q) => $q->where('event', 'like', 'transactions.%')->orWhere('event', 'like', 'accounts.%')->orWhere('event', 'like', 'categories.%'))->count());
        $this->assertSame(0, DB::table('activity_logs')->where('changes', 'like', '%1.00%')->count(), 'History never stores amounts.');
    }

    public function test_permission_keys_are_enforced(): void
    {
        $user = $this->makeUser();
        $a = $this->cash($user, '10.00');
        $t = $this->record($user, 'expense', '1.00', $a);

        // A custom role without transactions.delete (Regular Users only).
        $role = Role::query()->create(['name' => 'Fixture viewer', 'slug' => 'fixture-viewer', 'user_type' => 'regular', 'is_system' => false]);
        $keep = DB::table('permissions')->where('scope', 'own')->where('key', '!=', 'transactions.delete')->pluck('id');
        foreach ($keep as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $user->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();

        $this->actingAs($user->refresh())->delete('/my/transactions/'.$t->reference)->assertForbidden();
        $this->assertNotSoftDeleted('transactions', ['id' => $t->id]);
        $this->actingAs($user)->get('/my/transactions/'.$t->reference)->assertOk()->assertDontSee('Move to Recycle Bin');
    }
}
