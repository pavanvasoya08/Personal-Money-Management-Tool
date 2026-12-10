<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 35 of 64 — transaction_splits — class B; one row per category share; amounts add up to the parent
 * (checked by the service).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_splits', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('transaction_id', 26);
            $table->char('category_id', 26);
            $table->decimal('amount', 15, 2);
            $table->string('note', 255)->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_transaction_splits_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_transaction_splits_user_deleted');
            $table->index('deletion_batch_id', 'ix_transaction_splits_deletion_batch');
            $table->index('deleted_by', 'ix_transaction_splits_deleted_by');
            $table->index('created_by', 'ix_transaction_splits_created_by');
            $table->index('updated_by', 'ix_transaction_splits_updated_by');
            $table->index(['user_id', 'category_id'], 'ix_transaction_splits_user_category');

            $table->foreign('user_id', 'fk_transaction_splits_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['transaction_id', 'user_id'], 'fk_transaction_splits_transaction')->references(['id', 'user_id'])->on('transactions')->cascadeOnDelete();
            $table->foreign(['category_id', 'user_id'], 'fk_transaction_splits_category')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `transaction_splits` ADD CONSTRAINT `ck_transaction_splits_amount_positive` CHECK (`amount` > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_splits');
    }
};
