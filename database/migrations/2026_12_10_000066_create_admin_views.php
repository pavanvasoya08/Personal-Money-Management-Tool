<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration order step 4 — the 2 approved views (A1-14): event, user, timestamp and safe reference only.
 * Source: database/sql/schema/110_views.sql.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Re-runnable: a database wiped by migrate:fresh may still hold routines and views.
        DB::statement('DROP VIEW IF EXISTS `admin_login_view`');
        DB::statement('DROP VIEW IF EXISTS `admin_activity_view`');

        DB::unprepared(<<<'SQL'
            CREATE VIEW `admin_activity_view` AS
            SELECT
              a.`event_type`     AS `event`,
              u.`reference`      AS `user_reference`,
              u.`full_name`      AS `user_full_name`,
              a.`created_at`     AS `created_at`,
              a.`safe_reference` AS `safe_reference`
            FROM `activity_logs` a
            LEFT JOIN `users` u ON u.`id` = a.`user_id`
            WHERE a.`is_admin_visible` = 1;
            SQL);
        DB::unprepared(<<<'SQL'
            CREATE VIEW `admin_login_view` AS
            SELECT
              l.`event`      AS `event`,
              u.`reference`  AS `user_reference`,
              u.`full_name`  AS `user_full_name`,
              l.`created_at` AS `created_at`
            FROM `login_histories` l
            LEFT JOIN `users` u ON u.`id` = l.`user_id`;
            SQL);
    }

    public function down(): void
    {
        DB::statement('DROP VIEW IF EXISTS `admin_login_view`');
        DB::statement('DROP VIEW IF EXISTS `admin_activity_view`');
    }
};
