<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 44 of 64 — reconciliations — manual comparison with a statement (MRD Part 15); Recycle Bin only
 * while in progress.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliations', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('account_id', 26)->nullable();
            $table->char('card_id', 26)->nullable();
            $table->date('statement_date');
            $table->decimal('statement_closing_balance', 15, 2);
            $table->decimal('cleared_balance', 15, 2);
            $table->decimal('difference', 15, 2);
            $table->string('status', 30);
            $table->dateTime('completed_at')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_reconciliations_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_reconciliations_user_deleted');
            $table->index('deletion_batch_id', 'ix_reconciliations_deletion_batch');
            $table->index('deleted_by', 'ix_reconciliations_deleted_by');
            $table->index('created_by', 'ix_reconciliations_created_by');
            $table->index('updated_by', 'ix_reconciliations_updated_by');

            $table->foreign('user_id', 'fk_reconciliations_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['account_id', 'user_id'], 'fk_reconciliations_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['card_id', 'user_id'], 'fk_reconciliations_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `reconciliations` ADD CONSTRAINT `ck_reconciliations_one_target` CHECK ((`account_id` is not null) + (`card_id` is not null) = 1)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `reconciliations` ADD CONSTRAINT `ck_reconciliations_complete_balanced` CHECK (`status` <> 'completed' or `difference` = 0 and `completed_at` is not null)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliations');
    }
};
