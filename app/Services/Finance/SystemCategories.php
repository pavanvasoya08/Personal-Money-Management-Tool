<?php

namespace App\Services\Finance;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The five system categories every account receives (Schema, categories): the Calculation Rules post to them,
 * so they can be renamed but never archived or deleted. Idempotent: an existing row with the same
 * system_key (even renamed) is never duplicated or overwritten.
 *
 * The approved documents mention a user "starter set" of categories without listing it, so no other
 * category is created automatically; users add their own (owner decision pending).
 */
final class SystemCategories
{
    /** system_key => [default name, kind] */
    public const KEYS = [
        'interest_paid' => ['Interest Paid', 'expense'],
        'loan_fees' => ['Loan Fees', 'expense'],
        'interest_received' => ['Interest Received', 'income'],
        'loans_written_off' => ['Loans Written Off', 'expense'],
        'debt_forgiven' => ['Debt Forgiven', 'income'],
    ];

    /** @return int number of categories created */
    public function ensureFor(User|string $user): int
    {
        $userId = $user instanceof User ? (string) $user->getKey() : $user;

        return DB::transaction(function () use ($userId): int {
            DB::table('users')->where('id', $userId)->lockForUpdate()->value('id');
            $existing = DB::table('categories')->where('user_id', $userId)->whereNotNull('system_key')->pluck('system_key')->all();
            $now = now('UTC');
            $created = 0;
            $order = 900;
            foreach (self::KEYS as $key => [$name, $kind]) {
                $order++;
                if (in_array($key, $existing, true)) {
                    continue;
                }
                DB::table('categories')->insert([
                    'id' => (string) Str::ulid(), 'user_id' => $userId, 'parent_id' => null, 'name' => $name, 'kind' => $kind,
                    'icon' => null, 'color_token' => null, 'is_archived' => 0, 'sort_order' => $order, 'system_key' => $key,
                    'created_by' => $userId, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $created++;
            }

            return $created;
        });
    }
}
