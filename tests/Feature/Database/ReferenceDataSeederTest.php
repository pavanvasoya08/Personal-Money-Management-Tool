<?php

namespace Tests\Feature\Database;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Tests\DatabaseTestCase;

class ReferenceDataSeederTest extends DatabaseTestCase
{
    private function referenceDataCounts(): array
    {
        return array_map(fn (string $table) => DB::table($table)->count(), ['roles', 'permissions', 'role_permissions', 'payment_methods', 'application_settings']);
    }

    public function test_reference_data_counts(): void
    {
        $this->assertSame([3, 184, 478, 9, 12], $this->referenceDataCounts());
    }

    public function test_seeding_again_changes_nothing(): void
    {
        $before = DB::table('permissions')->orderBy('key')->get(['id', 'key', 'updated_at'])->toArray();
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame([3, 184, 478, 9, 12], $this->referenceDataCounts());
        $this->assertEquals($before, DB::table('permissions')->orderBy('key')->get(['id', 'key', 'updated_at'])->toArray());
    }

    public function test_confirmed_phase_3_decisions(): void
    {
        $this->assertSame('"Asia/Kolkata"', DB::table('application_settings')->where('key', 'default_timezone')->value('value'));
        $this->assertTrue(DB::table('permissions')->where('key', 'profile.edit')->exists());
        $this->assertTrue(DB::table('permissions')->where('key', 'transactions.perm_delete')->exists());
        $this->assertSame(147, DB::table('permissions')->where('scope', 'own')->count());
        $this->assertSame(37, DB::table('permissions')->where('scope', 'admin')->count());
    }

    public function test_seeders_create_no_user_accounts_or_financial_data(): void
    {
        foreach (['users', 'accounts', 'transactions', 'categories', 'contacts'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
    }
}
