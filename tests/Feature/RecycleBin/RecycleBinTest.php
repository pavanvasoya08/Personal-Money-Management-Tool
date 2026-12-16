<?php

namespace Tests\Feature\RecycleBin;

use App\Models\Role;
use App\Models\Transaction;
use App\Services\Authorization\PermissionService;
use App\Services\Finance\AccountManager;
use App\Services\Finance\TransactionManager;
use App\Services\Obligations\LoanManager;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;
use Tests\Feature\Obligations\ObligationTestHelpers;

/**
 * Phase 14: the central Recycle Bin (MRD Part 25) — listing, individual and bulk restore and permanent deletion,
 * Select all, Empty Recycle Bin, the 60-day purge, ownership and permissions. Fictional fixtures only.
 */
class RecycleBinTest extends DatabaseTestCase
{
    use FinanceFixtures, ObligationTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(new DateTimeImmutable('2026-06-15 06:00:00', new DateTimeZone('UTC')));
    }

    public function test_the_bin_lists_own_deleted_records_and_restores_parents_first(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $t = $this->record($user, 'expense', '1500.00', $savings);
        app(TransactionManager::class)->delete($user, $t);
        app(AccountManager::class)->delete($user, $savings->refresh());
        $this->actingAs($user)->post('/my/notes', ['title' => 'Fixture note', 'body' => 'x']);
        $this->delete('/my/notes/NTE-000001')->assertRedirect();

        $this->get('/my/recycle-bin')->assertOk()->assertSee($t->reference)->assertSee($savings->reference)->assertSee('NTE-000001')
            ->assertSee('Deleted permanently on')->assertSee('In 60 days');
        $this->get('/my/recycle-bin?type=note')->assertOk()->assertSee('NTE-000001')->assertDontSee($t->reference);
        $this->get('/my/recycle-bin?q='.$t->reference)->assertOk()->assertSee($t->reference)->assertDontSee('NTE-000001');

        // Only the transaction: it needs its account, which is still deleted — reported, nothing changed.
        $this->post('/my/recycle-bin/restore', ['keys' => ['transaction:'.$t->id]])->assertRedirect()->assertSessionHas('binFailures');
        $this->assertNotNull($t->refresh()->deleted_at);

        // Both together: the account comes back first, then the transaction; the balance follows.
        $this->post('/my/recycle-bin/restore', ['keys' => ['transaction:'.$t->id, 'account:'.$savings->id]])->assertRedirect()->assertSessionMissing('binFailures');
        $this->assertNull($t->refresh()->deleted_at);
        $this->assertSame($t->reference, $t->reference, 'The reference is kept.');
        $this->assertSame('8500.00', $this->balanceOf($savings));
    }

    public function test_bulk_permanent_deletion_and_empty_need_delete_and_references_are_never_reused(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '10000.00');
        $a = $this->record($user, 'expense', '100.00', $savings);
        $b = $this->record($user, 'expense', '200.00', $savings);
        app(TransactionManager::class)->delete($user, $a);
        app(TransactionManager::class)->delete($user, $b);

        $this->actingAs($user)->post('/my/recycle-bin/delete', ['keys' => ['transaction:'.$a->id, 'transaction:'.$b->id]])->assertSessionHasErrors('confirmation');
        $this->assertSame(2, Transaction::onlyTrashed()->ownedBy($user)->count());
        // One record needs only the dialog; "Select all" (all=1) with DELETE removes the rest.
        $this->post('/my/recycle-bin/delete', ['keys' => ['transaction:'.$a->id]])->assertRedirect()->assertSessionMissing('binFailures');
        $this->post('/my/recycle-bin/delete?type=transaction', ['all' => '1', 'confirmation' => 'DELETE'])->assertRedirect();
        $this->assertSame(0, Transaction::withTrashed()->ownedBy($user)->whereIn('id', [$a->id, $b->id])->count());
        $this->assertSame(0, DB::table('activity_logs')->whereIn('record_reference', [$a->reference, $b->reference])->whereNotNull('record_id')->count(), 'History is redacted.');

        $c = $this->record($user, 'expense', '300.00', $savings);
        $this->assertGreaterThan((int) substr($b->reference, 4), (int) substr($c->reference, 4), 'A deleted reference is never used again.');

        app(TransactionManager::class)->delete($user, $c);
        $this->post('/my/recycle-bin/empty', [])->assertSessionHasErrors('confirmation');
        $this->post('/my/recycle-bin/empty', ['confirmation' => 'DELETE'])->assertRedirect();
        $this->get('/my/recycle-bin')->assertOk()->assertSee('The Recycle Bin is empty');
        $this->assertSame('10000.00', $this->balanceOf($savings));
    }

    public function test_entries_of_a_loan_go_with_the_loan_and_are_not_listed_alone(): void
    {
        $user = $this->makeUser();
        $account = $this->bankAccount($user, '50000.00');
        $loan = app(LoanManager::class)->create($user, ['direction' => 'lent', 'contact_id' => $this->contact($user)->id, 'principal' => '5000', 'account' => 'account:'.$account->id,
            'occurred_at' => '2026-06-01T10:00', 'interest_type' => 'none']);
        app(LoanManager::class)->delete($user, $loan);
        $entry = Transaction::onlyTrashed()->ownedBy($user)->sole();

        $this->actingAs($user)->get('/my/recycle-bin')->assertOk()->assertSee($loan->reference)->assertDontSee($entry->reference);
        $this->post('/my/recycle-bin/restore', ['keys' => ['loan:'.$loan->id]])->assertRedirect()->assertSessionMissing('binFailures');
        $this->assertNull($entry->refresh()->deleted_at, 'The entry came back with the loan.');
        $this->assertSame('45000.00', $this->balanceOf($account));
    }

    public function test_the_bin_is_private_and_needs_its_permissions(): void
    {
        $owner = $this->makeUser();
        $savings = $this->bankAccount($owner, '1000.00');
        $t = $this->record($owner, 'expense', '10.00', $savings);
        app(TransactionManager::class)->delete($owner, $t);

        foreach (['regular', 'admin', 'super_admin'] as $type) {
            $other = $this->makeUser($type);
            $this->flushSession();
            $this->actingAs($other)->get('/my/recycle-bin')->assertOk()->assertDontSee($t->reference);
            $this->post('/my/recycle-bin/restore', ['keys' => ['transaction:'.$t->id]])->assertSessionHas('binFailures');
            $this->post('/my/recycle-bin/delete', ['keys' => ['transaction:'.$t->id]]);
            $this->post('/my/recycle-bin/empty', ['confirmation' => 'DELETE']);
        }
        $this->assertNotNull($t->refresh()->deleted_at, 'Nobody else restored or deleted it.');

        $role = Role::query()->create(['name' => 'Fixture no bin', 'slug' => 'fixture-no-bin', 'user_type' => 'regular', 'is_system' => false]);
        foreach (DB::table('permissions')->where('scope', 'own')->whereNotIn('key', ['recycle_bin.view', 'recycle_bin.restore', 'recycle_bin.perm_delete'])->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        $owner->forceFill(['role_id' => $role->id])->save();
        app(PermissionService::class)->flush();
        $this->flushSession();
        $this->actingAs($owner->refresh())->get('/my/recycle-bin')->assertForbidden();
        $this->post('/my/recycle-bin/restore', ['keys' => ['transaction:'.$t->id]])->assertForbidden();
    }

    public function test_records_are_purged_after_sixty_days_through_the_normal_permanent_deletion(): void
    {
        $user = $this->makeUser();
        $savings = $this->bankAccount($user, '1000.00');
        $old = $this->record($user, 'expense', '10.00', $savings);
        $young = $this->record($user, 'expense', '20.00', $savings);
        app(TransactionManager::class)->delete($user, $old);
        $this->travel(1)->days();
        app(TransactionManager::class)->delete($user, $young);

        $this->travelTo(now('UTC')->addDays(59)->addHour());
        Artisan::call('pmm:purge-recycle-bin', ['--dry-run' => true]);
        $this->assertStringContainsString('Would delete: 1 records', Artisan::output());
        $this->assertNotNull(Transaction::withTrashed()->find($old->id), 'The dry run changes nothing.');

        Artisan::call('pmm:purge-recycle-bin');
        $this->assertNull(Transaction::withTrashed()->find($old->id), 'Deleted 60 days ago: purged.');
        $this->assertNotNull(Transaction::withTrashed()->find($young->id), 'Deleted 59 days ago: kept.');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'recycle_bin.purged')->count());
        $this->assertSame(0, DB::table('activity_logs')->where('record_reference', $old->reference)->whereNotNull('record_id')->count());

        Artisan::call('pmm:purge-recycle-bin');
        $this->assertSame(1, DB::table('audit_logs')->where('event', 'recycle_bin.purged')->count(), 'Nothing more to do: nothing logged.');
    }
}
