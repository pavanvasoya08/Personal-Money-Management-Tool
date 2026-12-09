<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 42 of 64 — goals — (GOL) savings targets; a contribution sets money aside and is never an expense.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->decimal('target_amount', 15, 2);
            $table->date('target_date')->nullable();
            $table->char('linked_account_id', 26)->nullable();
            $table->decimal('saved_amount', 15, 2);
            $table->string('status', 30);
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_goals_id_user');
            $table->unique(['user_id', 'reference'], 'uq_goals_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_goals_user_deleted');
            $table->index('deletion_batch_id', 'ix_goals_deletion_batch');
            $table->index('deleted_by', 'ix_goals_deleted_by');
            $table->index('created_by', 'ix_goals_created_by');
            $table->index('updated_by', 'ix_goals_updated_by');

            $table->foreign('user_id', 'fk_goals_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['linked_account_id', 'user_id'], 'fk_goals_linked_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `goals` ADD CONSTRAINT `ck_goals_target_positive` CHECK (`target_amount` > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('goals');
    }
};
