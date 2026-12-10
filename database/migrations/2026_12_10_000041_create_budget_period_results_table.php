<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 41 of 64 — budget_period_results — class C; budget history written when a period ends (MRD Part
 * 14). `lines` is the approved column name (a MariaDB keyword, always quoted).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_period_results', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('budget_id', 26);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('limit_total', 15, 2);
            $table->decimal('spent_total', 15, 2);
            $table->json('lines');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_budget_period_results_id_user');
            $table->index('created_by', 'ix_budget_period_results_created_by');
            $table->index('updated_by', 'ix_budget_period_results_updated_by');
            $table->unique(['budget_id', 'period_start'], 'uq_budget_period_results_period');

            $table->foreign('user_id', 'fk_budget_period_results_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['budget_id', 'user_id'], 'fk_budget_period_results_budget')->references(['id', 'user_id'])->on('budgets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_period_results');
    }
};
