<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 32 of 64 — recurring_rules — (REC) never posts a transaction by itself; each due date creates an
 * occurrence the user confirms (R-2).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_rules', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->string('txn_type', 30);
            $table->decimal('amount', 15, 2);
            $table->char('source_account_id', 26)->nullable();
            $table->char('source_card_id', 26)->nullable();
            $table->char('destination_account_id', 26)->nullable();
            $table->char('destination_card_id', 26)->nullable();
            $table->char('category_id', 26)->nullable();
            $table->char('contact_id', 26)->nullable();
            $table->char('payment_method_id', 26)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('frequency', 30);
            $table->smallInteger('interval')->default(1);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('next_due_date')->nullable();
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_recurring_rules_id_user');
            $table->unique(['user_id', 'reference'], 'uq_recurring_rules_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_recurring_rules_user_deleted');
            $table->index('deletion_batch_id', 'ix_recurring_rules_deletion_batch');
            $table->index('deleted_by', 'ix_recurring_rules_deleted_by');
            $table->index('created_by', 'ix_recurring_rules_created_by');
            $table->index('updated_by', 'ix_recurring_rules_updated_by');
            $table->index(['status', 'next_due_date'], 'ix_recurring_rules_status_next_due');

            $table->foreign('user_id', 'fk_recurring_rules_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['source_account_id', 'user_id'], 'fk_recurring_rules_source_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['source_card_id', 'user_id'], 'fk_recurring_rules_source_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['destination_account_id', 'user_id'], 'fk_recurring_rules_destination_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['destination_card_id', 'user_id'], 'fk_recurring_rules_destination_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
            $table->foreign(['category_id', 'user_id'], 'fk_recurring_rules_category')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
            $table->foreign(['contact_id', 'user_id'], 'fk_recurring_rules_contact')->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
            $table->foreign('payment_method_id', 'fk_recurring_rules_payment_method')->references('id')->on('payment_methods')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `recurring_rules` ADD CONSTRAINT `ck_recurring_rules_one_source` CHECK ((`source_account_id` is not null) + (`source_card_id` is not null) = 1)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `recurring_rules` ADD CONSTRAINT `ck_recurring_rules_interval` CHECK (`interval` >= 1)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `recurring_rules` ADD CONSTRAINT `ck_recurring_rules_end_after_start` CHECK (`end_date` is null or `end_date` >= `start_date`)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_rules');
    }
};
