<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 33 of 64 — recurring_occurrences — class B; unique (rule, due date) blocks duplicates even if the
 * scheduler runs twice. The transaction points back through transactions.recurring_occurrence_id.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_occurrences', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('recurring_rule_id', 26);
            $table->date('due_date');
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_recurring_occurrences_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_recurring_occurrences_user_deleted');
            $table->index('deletion_batch_id', 'ix_recurring_occurrences_deletion_batch');
            $table->index('deleted_by', 'ix_recurring_occurrences_deleted_by');
            $table->index('created_by', 'ix_recurring_occurrences_created_by');
            $table->index('updated_by', 'ix_recurring_occurrences_updated_by');
            $table->unique(['recurring_rule_id', 'due_date'], 'uq_recurring_occurrences_rule_due');

            $table->foreign('user_id', 'fk_recurring_occurrences_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['recurring_rule_id', 'user_id'], 'fk_recurring_occurrences_recurring_rule')->references(['id', 'user_id'])->on('recurring_rules')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_occurrences');
    }
};
