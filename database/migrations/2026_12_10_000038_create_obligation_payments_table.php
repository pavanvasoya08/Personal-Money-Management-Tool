<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 38 of 64 — obligation_payments — class B; links one transaction to the loan, EMI plan, installment
 * or subscription charge it creates or pays (partial payments).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('obligation_payments', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('transaction_id', 26);
            $table->string('purpose', 30);
            $table->char('loan_id', 26)->nullable();
            $table->char('emi_id', 26)->nullable();
            $table->char('emi_installment_id', 26)->nullable();
            $table->char('subscription_charge_id', 26)->nullable();
            $table->decimal('amount_applied', 15, 2);
            $table->decimal('principal_part', 15, 2)->default('0.00');
            $table->decimal('interest_part', 15, 2)->default('0.00');
            $table->decimal('fee_part', 15, 2)->default('0.00');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_obligation_payments_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_obligation_payments_user_deleted');
            $table->index('deletion_batch_id', 'ix_obligation_payments_deletion_batch');
            $table->index('deleted_by', 'ix_obligation_payments_deleted_by');
            $table->index('created_by', 'ix_obligation_payments_created_by');
            $table->index('updated_by', 'ix_obligation_payments_updated_by');

            $table->foreign('user_id', 'fk_obligation_payments_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['transaction_id', 'user_id'], 'fk_obligation_payments_transaction')->references(['id', 'user_id'])->on('transactions')->cascadeOnDelete();
            $table->foreign(['loan_id', 'user_id'], 'fk_obligation_payments_loan')->references(['id', 'user_id'])->on('loans')->cascadeOnDelete();
            $table->foreign(['emi_id', 'user_id'], 'fk_obligation_payments_emi')->references(['id', 'user_id'])->on('emis')->cascadeOnDelete();
            $table->foreign(['emi_installment_id', 'user_id'], 'fk_obligation_payments_emi_installment')->references(['id', 'user_id'])->on('emi_installments')->cascadeOnDelete();
            $table->foreign(['subscription_charge_id', 'user_id'], 'fk_obligation_payments_subscription_charge')->references(['id', 'user_id'])->on('subscription_charges')->cascadeOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `obligation_payments` ADD CONSTRAINT `ck_obligation_payments_one_obligation` CHECK ((`loan_id` is not null) + (`emi_id` is not null) + (`emi_installment_id` is not null) + (`subscription_charge_id` is not null) = 1)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `obligation_payments` ADD CONSTRAINT `ck_obligation_payments_amount_positive` CHECK (`amount_applied` > 0)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `obligation_payments` ADD CONSTRAINT `ck_obligation_payments_parts_non_negative` CHECK (`principal_part` >= 0 and `interest_part` >= 0 and `fee_part` >= 0)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `obligation_payments` ADD CONSTRAINT `ck_obligation_payments_parts_sum` CHECK (`principal_part` + `interest_part` + `fee_part` = `amount_applied`)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('obligation_payments');
    }
};
