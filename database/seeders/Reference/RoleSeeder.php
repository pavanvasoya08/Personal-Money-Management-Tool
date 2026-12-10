<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** The three system roles (U-8). Existing rows are left as they are. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        DB::table('roles')->insertOrIgnore(array_map(
            fn (array $role): array => $role + ['is_system' => true, 'created_at' => $now, 'updated_at' => $now],
            Catalogue::roles(),
        ));
    }
}
