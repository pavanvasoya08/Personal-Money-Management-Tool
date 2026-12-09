<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 46 of 64 — financial_snapshots — (SNP) class C; monthly only (A1-10); generated at 02:00 on the
 * 5th in the user's timezone (U-7). Unique per user and month (N-10).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_snapshots', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->smallInteger('period_year');
            $table->tinyInteger('period_month');
            $table->smallInteger('version');
            $table->decimal('total_income', 15, 2);
            $table->decimal('total_expense', 15, 2);
            $table->decimal('net_savings', 15, 2);
            $table->decimal('total_assets', 15, 2);
            $table->decimal('total_liabilities', 15, 2);
            $table->decimal('net_worth', 15, 2);
            $table->json('figures');
            $table->string('calculation_rules_version', 20);
            $table->char('source_fingerprint', 64);
            $table->string('generated_by', 30);
            $table->dateTime('generated_at');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_financial_snapshots_id_user');
            $table->unique(['user_id', 'reference'], 'uq_financial_snapshots_user_reference');
            $table->index('created_by', 'ix_financial_snapshots_created_by');
            $table->index('updated_by', 'ix_financial_snapshots_updated_by');
            $table->unique(['user_id', 'period_year', 'period_month'], 'uq_financial_snapshots_user_month');

            $table->foreign('user_id', 'fk_financial_snapshots_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `financial_snapshots` ADD CONSTRAINT `ck_financial_snapshots_period_month` CHECK (`period_month` between 1 and 12)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `financial_snapshots` ADD CONSTRAINT `ck_financial_snapshots_version` CHECK (`version` >= 1)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_snapshots');
    }
};
