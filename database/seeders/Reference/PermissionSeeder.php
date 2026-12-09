<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The approved permission catalogue. The catalogue is seed-owned (never edited in the interface), so
 * metadata of an existing key is brought in line with the catalogue; updated_at changes only when
 * something actually changed.
 */
class PermissionSeeder extends Seeder
{
    private const FIELDS = ['module', 'action', 'scope', 'description', 'admin_grantable', 'admin_default'];

    public function run(): void
    {
        $now = now();
        $existing = DB::table('permissions')->get()->keyBy('key');

        foreach (Catalogue::permissions() as [$id, $key, $module, $action, $scope, $description, $grantable, $default]) {
            $values = [
                'module' => $module,
                'action' => $action,
                'scope' => $scope,
                'description' => $description,
                'admin_grantable' => $grantable,
                'admin_default' => $default,
            ];
            $row = $existing->get($key);

            if ($row === null) {
                DB::table('permissions')->insert(['id' => $id, 'key' => $key] + $values + ['created_at' => $now, 'updated_at' => $now]);

                continue;
            }

            $changed = array_filter(self::FIELDS, fn (string $field): bool => (string) $row->{$field} !== (string) $values[$field]);
            if ($changed !== []) {
                DB::table('permissions')->where('key', $key)->update($values + ['updated_at' => $now]);
            }
        }
    }
}
