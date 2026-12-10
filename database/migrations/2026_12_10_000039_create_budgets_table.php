<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 39 of 64 — budgets — (BDG) budget limits; repeats by default.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->string('period_type', 30);
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('repeats')->default(1);
            $table->decimal('total_limit', 15, 2)->nullable();
            $table->tinyInteger('alert_threshold_percent')->nullable();
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_budgets_id_user');
            $table->unique(['user_id', 'reference'], 'uq_budgets_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_budgets_user_deleted');
            $table->index('deletion_batch_id', 'ix_budgets_deletion_batch');
            $table->index('deleted_by', 'ix_budgets_deleted_by');
            $table->index('created_by', 'ix_budgets_created_by');
            $table->index('updated_by', 'ix_budgets_updated_by');

            $table->foreign('user_id', 'fk_budgets_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `budgets` ADD CONSTRAINT `ck_budgets_period_order` CHECK (`end_date` >= `start_date`)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `budgets` ADD CONSTRAINT `ck_budgets_alert_threshold` CHECK (`alert_threshold_percent` is null or `alert_threshold_percent` between 1 and 100)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
