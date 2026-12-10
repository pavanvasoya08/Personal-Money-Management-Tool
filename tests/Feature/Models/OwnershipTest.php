<?php

namespace Tests\Feature\Models;

use App\Exceptions\OwnershipViolation;
use App\Models\Account;
use App\Models\Category;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Tests\DatabaseTestCase;

class OwnershipTest extends DatabaseTestCase
{
    public function test_records_are_created_for_an_owner_with_a_per_user_reference(): void
    {
        $owner = $this->makeUser();
        $account = $this->makeCashAccount($owner);

        $this->assertTrue($account->isOwnedBy($owner));
        $this->assertSame('ACC-000001', $account->reference);
        $this->assertSame('ACC-000002', $this->makeCashAccount($owner, 'Second')->reference);
        $this->assertSame('ACC-000001', $this->makeCashAccount($this->makeUser(), 'Other')->reference, 'Sequences are per user.');
    }

    public function test_owner_scope_hides_other_users_records(): void
    {
        [$a, $b] = [$this->makeUser(), $this->makeUser()];
        $account = $this->makeCashAccount($a);

        $this->assertNotNull(Account::ownedBy($a)->find($account->id));
        $this->assertNull(Account::ownedBy($b)->find($account->id));
        $this->assertSame(0, $b->owned(Account::class)->count());
        $this->assertFalse($account->isOwnedBy($b));
    }

    public function test_user_id_is_never_mass_assignable(): void
    {
        $this->expectException(MassAssignmentException::class);
        new Category(['user_id' => $this->makeUser()->id, 'name' => 'X', 'kind' => 'expense']);
    }

    public function test_a_record_without_an_owner_is_refused(): void
    {
        $this->expectException(OwnershipViolation::class);
        (new Category(['name' => 'X', 'kind' => 'expense']))->save();
    }

    public function test_the_owner_of_a_record_cannot_change(): void
    {
        $category = $this->makeCategory($this->makeUser());
        $category->user_id = $this->makeUser()->id;

        $this->expectException(OwnershipViolation::class);
        $category->save();
    }

    public function test_owned_relations_never_cross_users(): void
    {
        [$a, $b] = [$this->makeUser(), $this->makeUser()];
        $parent = $this->makeCategory($a, 'Home');
        $child = Category::newForOwner($a, ['name' => 'Rent', 'kind' => 'expense', 'parent_id' => $parent->id]);
        $child->save();

        $this->assertTrue($child->refresh()->parent->is($parent));
        $this->assertCount(1, $parent->children);

        // The composite foreign key (parent_id, user_id) rejects a parent owned by someone else.
        $foreign = Category::newForOwner($b, ['name' => 'Sneaky', 'kind' => 'expense', 'parent_id' => $parent->id]);
        $this->expectException(QueryException::class);
        $foreign->save();
    }
}
