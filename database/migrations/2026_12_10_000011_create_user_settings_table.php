<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 11 of 64 — user_settings — one row per user; user_id is the primary key. Email defaults ON for
 * every account type (U-2, N-6); dashboard notifications are always on and have no column (D-12).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('user_id', 26)->primary();
            $table->string('timezone', 64);
            $table->string('language', 10)->default('en');
            $table->string('date_format', 20)->default('d M Y');
            $table->tinyInteger('fy_start_month')->default(4);
            $table->tinyInteger('reminder_lead_days')->nullable();
            $table->tinyInteger('overdue_repeat_days')->nullable();
            $table->boolean('email_budget_alerts')->default(1);
            $table->boolean('email_goal_achieved')->default(1);
            $table->json('dashboard_preferences')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index('created_by', 'ix_user_settings_created_by');
            $table->index('updated_by', 'ix_user_settings_updated_by');

            $table->foreign('user_id', 'fk_user_settings_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `user_settings` ADD CONSTRAINT `ck_user_settings_fy_start_month` CHECK (`fy_start_month` between 1 and 12)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('user_settings');
    }
};
