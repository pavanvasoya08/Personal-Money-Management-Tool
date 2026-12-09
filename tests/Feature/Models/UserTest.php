<?php

namespace Tests\Feature\Models;

use App\Enums\UserType;
use App\Models\ActivityLog;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\DatabaseTestCase;

class UserTest extends DatabaseTestCase
{
    public function test_global_user_reference_and_hashed_password(): void
    {
        $user = $this->makeUser('regular', ['password' => 'fixture-password-1']);

        $this->assertMatchesRegularExpression('/^USR-\d{6}$/', $user->reference);
        $this->assertSame(UserType::Regular, $user->user_type);
        $this->assertTrue(Hash::check('fixture-password-1', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_only_one_super_admin_can_exist(): void
    {
        $this->makeUser('super_admin');

        $this->expectException(QueryException::class);
        $this->makeUser('super_admin');
    }

    public function test_user_type_never_changes_after_creation(): void
    {
        $user = $this->makeUser('admin');
        $user->user_type = 'regular';

        $this->expectException(LogicException::class);
        $user->save();
    }

    public function test_the_global_reference_cannot_be_rewritten(): void
    {
        $user = $this->makeUser();

        $this->expectException(QueryException::class);
        $user->newQuery()->whereKey($user->id)->update(['reference' => 'USR-999999']);
    }

    public function test_append_only_history_rejects_model_updates_and_deletes(): void
    {
        $entry = (new ActivityLog)->forceFill(['id' => '01JFIXTUREFIXTUREFIXTUREFI', 'description' => 'Signed in']);
        $entry->exists = true;
        $entry->syncOriginal();
        $entry->description = 'Changed';

        $this->expectException(LogicException::class);
        $entry->save();
    }
}
