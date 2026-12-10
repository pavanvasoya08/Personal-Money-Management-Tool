<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 25 of 64 — accounts — (ACC) bank and cash accounts (R-5). Only the last 4 digits of an account
 * number are stored.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('account_type', 30);
            $table->char('bank_institution_id', 26)->nullable();
            $table->string('bank_account_subtype', 30)->nullable();
            $table->string('name', 150);
            $table->char('account_number_last4', 4)->nullable();
            $table->decimal('opening_balance', 15, 2)->default('0.00');
            $table->date('opening_balance_date');
            $table->decimal('current_balance', 15, 2)->default('0.00');
            $table->string('status', 30)->default('active');
            $table->boolean('include_in_net_worth')->default(1);
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_accounts_id_user');
            $table->unique(['user_id', 'reference'], 'uq_accounts_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_accounts_user_deleted');
            $table->index('deletion_batch_id', 'ix_accounts_deletion_batch');
            $table->index('deleted_by', 'ix_accounts_deleted_by');
            $table->index('created_by', 'ix_accounts_created_by');
            $table->index('updated_by', 'ix_accounts_updated_by');

            $table->foreign('user_id', 'fk_accounts_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['bank_institution_id', 'user_id'], 'fk_accounts_bank_institution')->references(['id', 'user_id'])->on('bank_institutions')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `accounts` ADD CONSTRAINT `ck_accounts_bank_needs_institution` CHECK (`account_type` <> 'bank' or `bank_institution_id` is not null)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `accounts` ADD CONSTRAINT `ck_accounts_last4_digits` CHECK (`account_number_last4` is null or `account_number_last4` regexp '^[0-9]{4}$')
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
