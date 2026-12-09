<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 28 of 64 — emis — (EMI) EMI plans. disbursement_mode to_account / to_seller (D-07) / none (card
 * EMIs).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emis', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->char('lender_contact_id', 26)->nullable();
            $table->string('source', 30);
            $table->string('disbursement_mode', 30);
            $table->char('card_id', 26)->nullable();
            $table->decimal('principal', 15, 2);
            $table->decimal('interest_rate_annual', 6, 3);
            $table->smallInteger('tenure_months');
            $table->decimal('emi_amount', 15, 2);
            $table->date('first_due_date');
            $table->char('payment_account_id', 26)->nullable();
            $table->decimal('outstanding_principal', 15, 2);
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_emis_id_user');
            $table->unique(['user_id', 'reference'], 'uq_emis_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_emis_user_deleted');
            $table->index('deletion_batch_id', 'ix_emis_deletion_batch');
            $table->index('deleted_by', 'ix_emis_deleted_by');
            $table->index('created_by', 'ix_emis_created_by');
            $table->index('updated_by', 'ix_emis_updated_by');

            $table->foreign('user_id', 'fk_emis_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['lender_contact_id', 'user_id'], 'fk_emis_lender_contact')->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
            $table->foreign(['card_id', 'user_id'], 'fk_emis_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['payment_account_id', 'user_id'], 'fk_emis_payment_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `emis` ADD CONSTRAINT `ck_emis_tenure_months` CHECK (`tenure_months` between 1 and 600)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `emis` ADD CONSTRAINT `ck_emis_card_emi` CHECK (`source` <> 'card_emi' or `card_id` is not null and `disbursement_mode` = 'none')
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `emis` ADD CONSTRAINT `ck_emis_loan_disbursement` CHECK (`source` not in ('bank_loan','other') or `disbursement_mode` in ('to_account','to_seller'))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('emis');
    }
};
