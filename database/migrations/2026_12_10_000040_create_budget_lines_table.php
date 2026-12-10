<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 40 of 64 — budget_lines — class B; per-category limits.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_lines', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('budget_id', 26);
            $table->char('category_id', 26);
            $table->decimal('limit_amount', 15, 2);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_budget_lines_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_budget_lines_user_deleted');
            $table->index('deletion_batch_id', 'ix_budget_lines_deletion_batch');
            $table->index('deleted_by', 'ix_budget_lines_deleted_by');
            $table->index('created_by', 'ix_budget_lines_created_by');
            $table->index('updated_by', 'ix_budget_lines_updated_by');
            $table->unique(['budget_id', 'category_id'], 'uq_budget_lines_budget_category');

            $table->foreign('user_id', 'fk_budget_lines_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['budget_id', 'user_id'], 'fk_budget_lines_budget')->references(['id', 'user_id'])->on('budgets')->cascadeOnDelete();
            $table->foreign(['category_id', 'user_id'], 'fk_budget_lines_category')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `budget_lines` ADD CONSTRAINT `ck_budget_lines_limit_positive` CHECK (`limit_amount` > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
    }
};
