<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 45 of 64 — reconciliation_items — class B; ticked transactions.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_items', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('reconciliation_id', 26);
            $table->char('transaction_id', 26);
            $table->boolean('is_cleared')->default(0);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_reconciliation_items_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_reconciliation_items_user_deleted');
            $table->index('deletion_batch_id', 'ix_reconciliation_items_deletion_batch');
            $table->index('deleted_by', 'ix_reconciliation_items_deleted_by');
            $table->index('created_by', 'ix_reconciliation_items_created_by');
            $table->index('updated_by', 'ix_reconciliation_items_updated_by');
            $table->unique(['reconciliation_id', 'transaction_id'], 'uq_reconciliation_items_txn');

            $table->foreign('user_id', 'fk_reconciliation_items_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['reconciliation_id', 'user_id'], 'fk_reconciliation_items_reconciliation')->references(['id', 'user_id'])->on('reconciliations')->cascadeOnDelete();
            $table->foreign(['transaction_id', 'user_id'], 'fk_reconciliation_items_transaction')->references(['id', 'user_id'])->on('transactions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_items');
    }
};
