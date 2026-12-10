<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 34 of 64 — transactions — (TXN) every movement of money. Exactly one source; transfers exactly one
 * destination.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('type', 30);
            $table->string('status', 30)->default('completed');
            $table->dateTime('occurred_at')->default(DB::raw('UTC_TIMESTAMP()'));
            $table->decimal('amount', 15, 2);
            $table->char('source_account_id', 26)->nullable();
            $table->char('source_card_id', 26)->nullable();
            $table->char('funding_emi_id', 26)->nullable();
            $table->char('write_off_loan_id', 26)->nullable();
            $table->char('debit_card_id', 26)->nullable();
            $table->char('destination_account_id', 26)->nullable();
            $table->char('destination_card_id', 26)->nullable();
            $table->char('category_id', 26)->nullable();
            $table->boolean('is_split')->default(0);
            $table->char('contact_id', 26)->nullable();
            $table->char('payment_method_id', 26)->nullable();
            $table->char('refund_of_transaction_id', 26)->nullable();
            $table->string('description', 255)->nullable();
            $table->text('notes')->nullable();
            $table->char('recurring_occurrence_id', 26)->nullable();
            $table->boolean('duplicate_warning_overridden')->default(0);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_transactions_id_user');
            $table->unique(['user_id', 'reference'], 'uq_transactions_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_transactions_user_deleted');
            $table->index('deletion_batch_id', 'ix_transactions_deletion_batch');
            $table->index('deleted_by', 'ix_transactions_deleted_by');
            $table->index('created_by', 'ix_transactions_created_by');
            $table->index('updated_by', 'ix_transactions_updated_by');
            $table->unique('recurring_occurrence_id', 'uq_transactions_recurring_occurrence');
            $table->unique('write_off_loan_id', 'uq_transactions_write_off_loan');
            $table->index(['user_id', 'status', 'occurred_at'], 'ix_transactions_user_status_occurred');
            $table->index(['user_id', 'type', 'occurred_at'], 'ix_transactions_user_type_occurred');
            $table->index(['user_id', 'source_account_id', 'occurred_at'], 'ix_transactions_user_src_account_occurred');
            $table->index(['user_id', 'source_card_id', 'occurred_at'], 'ix_transactions_user_src_card_occurred');
            $table->index(['user_id', 'destination_account_id', 'occurred_at'], 'ix_transactions_user_dst_account_occurred');
            $table->index(['user_id', 'destination_card_id', 'occurred_at'], 'ix_transactions_user_dst_card_occurred');
            $table->index(['user_id', 'category_id', 'occurred_at'], 'ix_transactions_user_category_occurred');
            $table->index(['user_id', 'amount', 'occurred_at'], 'ix_transactions_user_amount_occurred');
            $table->index(['user_id', 'debit_card_id'], 'ix_transactions_user_debit_card');
            $table->index(['user_id', 'funding_emi_id'], 'ix_transactions_user_funding_emi');
            $table->fullText(['description', 'notes'], 'ft_transactions_description_notes');

            $table->foreign('user_id', 'fk_transactions_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['source_account_id', 'user_id'], 'fk_transactions_source_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['destination_account_id', 'user_id'], 'fk_transactions_destination_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['source_card_id', 'user_id'], 'fk_transactions_source_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['debit_card_id', 'user_id'], 'fk_transactions_debit_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['destination_card_id', 'user_id'], 'fk_transactions_destination_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['funding_emi_id', 'user_id'], 'fk_transactions_funding_emi')->references(['id', 'user_id'])->on('emis')->restrictOnDelete();
            $table->foreign(['write_off_loan_id', 'user_id'], 'fk_transactions_write_off_loan')->references(['id', 'user_id'])->on('loans')->restrictOnDelete();
            $table->foreign(['category_id', 'user_id'], 'fk_transactions_category')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
            $table->foreign(['contact_id', 'user_id'], 'fk_transactions_contact')->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
            $table->foreign(['refund_of_transaction_id', 'user_id'], 'fk_transactions_refund_of')->references(['id', 'user_id'])->on('transactions')->restrictOnDelete();
            $table->foreign(['recurring_occurrence_id', 'user_id'], 'fk_transactions_recurring_occurrence')->references(['id', 'user_id'])->on('recurring_occurrences')->restrictOnDelete();
            $table->foreign('payment_method_id', 'fk_transactions_payment_method')->references('id')->on('payment_methods')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_amount_positive` CHECK (`amount` > 0)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_one_source` CHECK ((`source_account_id` is not null) + (`source_card_id` is not null) + (`funding_emi_id` is not null) + (`write_off_loan_id` is not null) = 1)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_destination` CHECK (`type` = 'transfer' and (`destination_account_id` is not null) + (`destination_card_id` is not null) = 1 or `type` <> 'transfer' and `destination_account_id` is null and `destination_card_id` is null)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_destination_differs` CHECK ((`destination_account_id` is null or `source_account_id` is null or `destination_account_id` <> `source_account_id`) and (`destination_card_id` is null or `source_card_id` is null or `destination_card_id` <> `source_card_id`))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_funding_emi` CHECK (`funding_emi_id` is null or `type` = 'expense' and `status` = 'completed')
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_write_off` CHECK (`write_off_loan_id` is null or `type` in ('expense','income') and `status` = 'completed')
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_refund_link` CHECK (`type` = 'refund' = (`refund_of_transaction_id` is not null))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_refund_not_self` CHECK (`refund_of_transaction_id` is null or `refund_of_transaction_id` <> `id`)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_split_no_category` CHECK (`is_split` = 0 or `category_id` is null)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `transactions` ADD CONSTRAINT `ck_transactions_no_category_types` CHECK (`type` not in ('transfer','obligation_out','obligation_in') or `category_id` is null)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
