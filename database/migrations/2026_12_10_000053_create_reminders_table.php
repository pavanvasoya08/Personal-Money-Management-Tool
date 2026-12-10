<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 53 of 64 — reminders — (REM) payment and custom reminders with overdue escalation (A1-07, I-8).
 * Timing NULL = inherit: reminder > user setting > system default (D-14).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminders', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->char('emi_installment_id', 26)->nullable();
            $table->char('subscription_charge_id', 26)->nullable();
            $table->char('loan_id', 26)->nullable();
            $table->char('card_id', 26)->nullable();
            $table->char('recurring_occurrence_id', 26)->nullable();
            $table->string('title', 200);
            $table->decimal('amount_due', 15, 2)->nullable();
            $table->date('due_date');
            $table->tinyInteger('lead_days')->nullable();
            $table->tinyInteger('overdue_repeat_days')->nullable();
            $table->dateTime('next_send_at')->nullable();
            $table->string('status', 30);
            $table->dateTime('completed_at')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_reminders_id_user');
            $table->unique(['user_id', 'reference'], 'uq_reminders_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_reminders_user_deleted');
            $table->index('deletion_batch_id', 'ix_reminders_deletion_batch');
            $table->index('deleted_by', 'ix_reminders_deleted_by');
            $table->index('created_by', 'ix_reminders_created_by');
            $table->index('updated_by', 'ix_reminders_updated_by');
            $table->index(['status', 'next_send_at'], 'ix_reminders_status_next_send');

            $table->foreign('user_id', 'fk_reminders_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['emi_installment_id', 'user_id'], 'fk_reminders_emi_installment')->references(['id', 'user_id'])->on('emi_installments')->restrictOnDelete();
            $table->foreign(['subscription_charge_id', 'user_id'], 'fk_reminders_subscription_charge')->references(['id', 'user_id'])->on('subscription_charges')->restrictOnDelete();
            $table->foreign(['loan_id', 'user_id'], 'fk_reminders_loan')->references(['id', 'user_id'])->on('loans')->restrictOnDelete();
            $table->foreign(['card_id', 'user_id'], 'fk_reminders_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['recurring_occurrence_id', 'user_id'], 'fk_reminders_recurring_occurrence')->references(['id', 'user_id'])->on('recurring_occurrences')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `reminders` ADD CONSTRAINT `ck_reminders_at_most_one_source` CHECK ((`emi_installment_id` is not null) + (`subscription_charge_id` is not null) + (`loan_id` is not null) + (`card_id` is not null) + (`recurring_occurrence_id` is not null) <= 1)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
