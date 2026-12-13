<?php

namespace Tests\Feature\Finance;

use App\Models\Transaction;
use App\Services\Finance\ContactManager;
use App\Services\Finance\TransactionManager;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/**
 * Duplicate transaction warning (T-38) and transaction correction history (MRD Part 9; Schema,
 * transaction_corrections). Fictional fixtures only.
 */
class DuplicatesAndCorrectionsTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_t38_a_possible_duplicate_warns_but_never_blocks(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $food = $this->category($user);
        $form = ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '250', 'holding' => 'account:'.$a->id, 'category_id' => $food->id, 'description' => 'Fixture lunch'];

        $this->actingAs($user)->post('/my/transactions', $form)->assertRedirect('/my/transactions/TXN-000001');

        // Same type, amount and account within 24 hours, no payee on either: warning, nothing saved.
        $this->actingAs($user)->from('/my/transactions/create')->post('/my/transactions', ['occurred_at' => '2026-05-11T09:00'] + $form)
            ->assertRedirect('/my/transactions/create')->assertSessionHas('duplicates', fn ($m) => $m[0]['reference'] === 'TXN-000001');
        $this->assertSame(1, Transaction::query()->ownedBy($user)->count());
        $this->actingAs($user)->withSession(['duplicates' => [['reference' => 'TXN-000001', 'occurred_at' => '2026-05-10 05:00:00', 'amount' => '250.00', 'description' => 'Fixture lunch']], '_old_input' => $form])
            ->get('/my/transactions/create')->assertOk()->assertSee('looks like an entry you already recorded')->assertSee('save anyway');

        // Save anyway: the override is recorded.
        $this->actingAs($user)->post('/my/transactions', ['occurred_at' => '2026-05-11T09:00', 'confirm_duplicate' => '1'] + $form)->assertRedirect('/my/transactions/TXN-000002');
        $this->assertTrue(Transaction::query()->ownedBy($user)->where('reference', 'TXN-000002')->sole()->duplicate_warning_overridden);
        $this->assertFalse(Transaction::query()->ownedBy($user)->where('reference', 'TXN-000001')->sole()->duplicate_warning_overridden);
    }

    public function test_entries_that_differ_do_not_warn(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $b = $this->cash($user);
        $food = $this->category($user);
        $contact = app(ContactManager::class)->create($user, ['name' => 'Fixture Cafe', 'contact_type' => 'organization']);
        $form = ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '250', 'holding' => 'account:'.$a->id, 'category_id' => $food->id];
        $this->actingAs($user)->post('/my/transactions', $form)->assertRedirect();

        foreach ([
            ['occurred_at' => '2026-05-11T10:31'],   // more than 24 hours later
            ['amount' => '250.01'],                  // another amount
            ['holding' => 'account:'.$b->id],        // another account
            ['contact_id' => $contact->id],          // a payee on one side only
        ] as $change) {
            $this->actingAs($user)->post('/my/transactions', $change + $form)->assertSessionMissing('duplicates')->assertRedirect();
        }
        // A cancelled earlier entry is not a duplicate candidate.
        $first = Transaction::query()->ownedBy($user)->where('reference', 'TXN-000001')->sole();
        app(TransactionManager::class)->update($user, $first, ['status' => 'cancelled'] + $form);
        $this->actingAs($user)->post('/my/transactions', $form)->assertSessionMissing('duplicates')->assertRedirect();
    }

    public function test_every_change_is_kept_in_the_correction_history(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user, '1000.00', name: 'Fixture Savings');
        $food = $this->category($user, 'expense', 'Fixture Food');
        $fun = $this->category($user, 'expense', 'Fixture Fun');
        $t = $this->record($user, 'expense', '100.00', $a, $food, '2026-05-10T10:30');
        $manager = app(TransactionManager::class);

        $created = DB::table('transaction_corrections')->where('transaction_id', $t->id)->sole();
        $this->assertSame('created', $created->action);
        $this->assertSame('TXN-000001', $created->transaction_reference);
        $this->assertSame($user->id, $created->actor_id);
        $this->assertSame('100.00', json_decode($created->new_values, true)['amount']);
        $this->assertSame('Fixture Food', json_decode($created->new_values, true)['category']);

        $manager->update($user, $t->refresh(), ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '120.50', 'holding' => 'account:'.$a->id, 'category_id' => $fun->id, 'description' => 'Fixture cinema']);
        $edit = DB::table('transaction_corrections')->where('transaction_id', $t->id)->where('action', 'updated')->sole();
        $this->assertSame(['amount', 'category', 'description'], json_decode($edit->changed_fields, true));
        $this->assertSame(['amount' => '100.00', 'category' => 'Fixture Food', 'description' => null], json_decode($edit->old_values, true));
        $this->assertSame(['amount' => '120.50', 'category' => 'Fixture Fun', 'description' => 'Fixture cinema'], json_decode($edit->new_values, true));

        // Saving without a change adds nothing.
        $manager->update($user, $t->refresh(), ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:30', 'amount' => '120.50', 'holding' => 'account:'.$a->id, 'category_id' => $fun->id, 'description' => 'Fixture cinema']);
        $this->assertSame(1, DB::table('transaction_corrections')->where('transaction_id', $t->id)->where('action', 'updated')->count());

        $this->actingAs($user)->get('/my/transactions/TXN-000001')->assertOk()->assertSee('Correction history')->assertSee('₹100.00')->assertSee('₹120.50')->assertSee('Fixture Fun');

        $manager->delete($user, $t->refresh());
        $manager->restore($user, Transaction::onlyTrashed()->findOrFail($t->id));
        $this->assertSame(['created', 'updated', 'deleted', 'restored'], DB::table('transaction_corrections')->where('transaction_id', $t->id)->orderBy('created_at')->orderBy('id')->pluck('action')->all());

        // History rows cannot be changed or removed by the application.
        $this->expectException(QueryException::class);
        DB::table('transaction_corrections')->where('transaction_id', $t->id)->update(['action' => 'created']);
    }

    public function test_permanent_deletion_redacts_the_correction_history(): void
    {
        $user = $this->makeUser();
        $a = $this->bankAccount($user);
        $t = $this->record($user, 'expense', '100.00', $a);
        $manager = app(TransactionManager::class);
        $manager->delete($user, $t);
        $manager->forceDelete($user, Transaction::onlyTrashed()->findOrFail($t->id));

        $rows = DB::table('transaction_corrections')->where('transaction_reference', $t->reference)->orderBy('created_at')->orderBy('id')->get();
        $this->assertSame(['created', 'deleted', 'permanently_deleted'], $rows->pluck('action')->all());
        foreach ($rows as $row) {
            $this->assertNull($row->transaction_id);
            $this->assertNull($row->old_values);
            $this->assertNull($row->new_values);
            $this->assertSame($user->id, $row->actor_id);
        }
    }

    public function test_only_the_owner_sees_a_transactions_history(): void
    {
        $owner = $this->makeUser();
        $t = $this->record($owner, 'expense', '100.00', $this->bankAccount($owner));
        $others = [];
        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $others[$type] = $this->makeUser($type);
            $this->actingAs($others[$type])->get('/my/transactions/'.$t->reference)->assertNotFound();
        }
        // No administrative screen shows correction values (only one Super Admin can exist).
        $super = $others['super_admin'];
        $this->actingAs($super)->get('/admin/activity')->assertOk()->assertDontSee('100.00');
        $this->actingAs($super)->get('/admin/audit')->assertOk()->assertDontSee($t->reference);
    }
}
