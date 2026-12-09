<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 30 of 64 — subscriptions — (SUB) subscriptions; category_id is the expense category used when a
 * charge is paid.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->char('contact_id', 26)->nullable();
            $table->decimal('amount', 15, 2);
            $table->string('billing_cycle', 30);
            $table->smallInteger('cycle_days')->nullable();
            $table->date('next_renewal_date');
            $table->char('category_id', 26);
            $table->char('payment_account_id', 26)->nullable();
            $table->char('payment_card_id', 26)->nullable();
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_subscriptions_id_user');
            $table->unique(['user_id', 'reference'], 'uq_subscriptions_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_subscriptions_user_deleted');
            $table->index('deletion_batch_id', 'ix_subscriptions_deletion_batch');
            $table->index('deleted_by', 'ix_subscriptions_deleted_by');
            $table->index('created_by', 'ix_subscriptions_created_by');
            $table->index('updated_by', 'ix_subscriptions_updated_by');

            $table->foreign('user_id', 'fk_subscriptions_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['contact_id', 'user_id'], 'fk_subscriptions_contact')->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
            $table->foreign(['category_id', 'user_id'], 'fk_subscriptions_category')->references(['id', 'user_id'])->on('categories')->restrictOnDelete();
            $table->foreign(['payment_account_id', 'user_id'], 'fk_subscriptions_payment_account')->references(['id', 'user_id'])->on('accounts')->restrictOnDelete();
            $table->foreign(['payment_card_id', 'user_id'], 'fk_subscriptions_payment_card')->references(['id', 'user_id'])->on('cards')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `subscriptions` ADD CONSTRAINT `ck_subscriptions_custom_days` CHECK (`billing_cycle` <> 'custom_days' or `cycle_days` is not null)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `subscriptions` ADD CONSTRAINT `ck_subscriptions_one_default_source` CHECK (`payment_account_id` is null or `payment_card_id` is null)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
