<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 43 of 64 — goal_contributions — class B; contributions and withdrawals.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goal_contributions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('goal_id', 26);
            $table->string('direction', 30);
            $table->decimal('amount', 15, 2);
            $table->dateTime('occurred_at');
            $table->char('transaction_id', 26)->nullable();
            $table->string('note', 255)->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_goal_contributions_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_goal_contributions_user_deleted');
            $table->index('deletion_batch_id', 'ix_goal_contributions_deletion_batch');
            $table->index('deleted_by', 'ix_goal_contributions_deleted_by');
            $table->index('created_by', 'ix_goal_contributions_created_by');
            $table->index('updated_by', 'ix_goal_contributions_updated_by');

            $table->foreign('user_id', 'fk_goal_contributions_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['goal_id', 'user_id'], 'fk_goal_contributions_goal')->references(['id', 'user_id'])->on('goals')->cascadeOnDelete();
            $table->foreign(['transaction_id', 'user_id'], 'fk_goal_contributions_transaction')->references(['id', 'user_id'])->on('transactions')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `goal_contributions` ADD CONSTRAINT `ck_goal_contributions_amount_positive` CHECK (`amount` > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('goal_contributions');
    }
};
