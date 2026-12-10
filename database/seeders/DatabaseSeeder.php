<?php

namespace Database\Seeders;

use Database\Seeders\Reference\ReferenceDataSeeder;
use Illuminate\Database\Seeder;

/**
 * Production-safe seeding: system reference data only. No users, no Super Admin (created later by a
 * server command), no passwords, no per-user or demonstration data. Test fixtures live in tests/.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferenceDataSeeder::class);
    }
}
