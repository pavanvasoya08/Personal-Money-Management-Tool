<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 26 of 64 — cards — (CRD) debit, credit and prepaid cards. No full number, CVV, PIN or expiry date
 * (D-04, I-3).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cards', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('card_type', 30);
            $table->string('name', 150);
            $table->char('issuer_bank_institution_id', 26)->nullable();
            $table->string('network', 30)->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->char('linked_account_id', 26)->nullable();
            $table->decimal('credit_limit', 15, 2)->nullable();
            $table->decimal('opening_outstanding', 15, 2)->default('0.00');
            $table->date('opening_outstanding_date')->nullable();
            $table->tinyInteger('statement_day')->nullable();
            $table->tinyInteger('payment_due_day')->nullable();
            $table->decimal('current_outstanding', 15, 2)->default('0.00');
            $table->string('status', 30)->default('active');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_cards_id_user');
            $table->unique(['user_id', 'reference'], 'uq_cards_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_cards_user_deleted');
            $table->index('deletion_batch_id', 'ix_cards_deletion_batch');
            $table->index('deleted_by', 'ix_cards_deleted_by');
            $table->index('created_by', 'ix_cards_created_by');
            $table->index('updated_by', 'ix_cards_updated_by');

            $table->foreign('user_id', 'fk_cards_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['issuer_bank_institution_id', 'user_id'], 'fk_cards_issuer_bank_institution')->references(['id', 'user_id'])->on('bank_institutions')->restrictOnDelete();
            $table->foreign(['linked_account_id', 'user_id'], 'fk_cards_linked_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `cards` ADD CONSTRAINT `ck_cards_debit_needs_linked_account` CHECK (`card_type` <> 'debit' or `linked_account_id` is not null)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `cards` ADD CONSTRAINT `ck_cards_statement_day` CHECK (`statement_day` is null or `statement_day` between 1 and 31)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `cards` ADD CONSTRAINT `ck_cards_payment_due_day` CHECK (`payment_due_day` is null or `payment_due_day` between 1 and 31)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `cards` ADD CONSTRAINT `ck_cards_last4_digits` CHECK (`card_last4` is null or `card_last4` regexp '^[0-9]{4}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('cards');
    }
};
