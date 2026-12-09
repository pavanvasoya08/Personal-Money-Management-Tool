<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the approved system reference data in one database transaction. Repeatable: running it again
 * creates nothing new and never overwrites a value the Super Admin or a user has saved.
 */
class ReferenceDataSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $this->call([
                RoleSeeder::class,
                PermissionSeeder::class,
                RolePermissionSeeder::class,
                PaymentMethodSeeder::class,
                ApplicationSettingSeeder::class,
            ]);
        });
    }
}
