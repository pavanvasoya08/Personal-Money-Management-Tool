<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Approved application setting defaults: one-time-code rules (U-3, N-9), default financial-year start
 * (D-13) and the default timezone for new users. A value the Super Admin has changed is never overwritten.
 */
class ApplicationSettingSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $rows = [];
        foreach (Catalogue::settings() as $key => $json) {
            $rows[] = ['key' => $key, 'value' => $json, 'updated_by' => null, 'updated_at' => $now];
        }
        DB::table('application_settings')->insertOrIgnore($rows);
    }
}
