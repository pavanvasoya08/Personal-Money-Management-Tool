<?php

namespace Tests;

use App\Models\Account;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use App\Services\References\ReferenceAllocator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Fictional fixtures for database tests. Never real people, never real amounts. */
trait CreatesFixtures
{
    /** Fictional password every fixture account gets (letters and numbers, 10+ characters). */
    protected static string $fixturePassword = 'Fixture-pass-2026';

    protected function makeUser(string $type = 'regular', array $attributes = []): User
    {
        $slug = ['super_admin' => 'super-admin', 'admin' => 'admin', 'regular' => 'regular-user'][$type];
        $user = new User;
        $user->forceFill($attributes + [
            'role_id' => Role::query()->where('slug', $slug)->value('id'),
            'user_type' => $type,
            'full_name' => 'Fixture '.Str::title(Str::random(5)),
            'email' => Str::lower(Str::random(12)).'@example.test',
            'password' => self::$fixturePassword,
            'status' => 'active',
            'email_verified_at' => now('UTC'),
        ])->save();

        DB::table('user_settings')->insert([
            'user_id' => $user->getKey(), 'timezone' => 'Asia/Kolkata', 'language' => 'en', 'date_format' => 'd M Y', 'fy_start_month' => 4,
            'email_budget_alerts' => 1, 'email_goal_achieved' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ]);

        return $user->refresh();
    }

    protected function makeCashAccount(User $owner, string $name = 'Wallet'): Account
    {
        return DB::transaction(function () use ($owner, $name): Account {
            $account = Account::newForOwner($owner, [
                'account_type' => 'cash',
                'name' => $name,
                'opening_balance_date' => '2026-04-01',
            ]);
            $account->reference = app(ReferenceAllocator::class)->next($owner, 'ACC');
            $account->save();

            return $account->refresh();
        });
    }

    protected function makeCategory(User $owner, string $name = 'Groceries', string $kind = 'expense'): Category
    {
        $category = Category::newForOwner($owner, ['name' => $name, 'kind' => $kind]);
        $category->save();

        return $category->refresh();
    }
}
