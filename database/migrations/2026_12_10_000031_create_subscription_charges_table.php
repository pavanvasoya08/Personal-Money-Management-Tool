<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 31 of 64 — subscription_charges — class B; one row per billing cycle. amount_due is copied when
 * the cycle opens.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_charges', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('subscription_id', 26);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount_due', 15, 2);
            $table->decimal('amount_paid', 15, 2)->default('0.00');
            $table->string('status', 30);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_subscription_charges_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_subscription_charges_user_deleted');
            $table->index('deletion_batch_id', 'ix_subscription_charges_deletion_batch');
            $table->index('deleted_by', 'ix_subscription_charges_deleted_by');
            $table->index('created_by', 'ix_subscription_charges_created_by');
            $table->index('updated_by', 'ix_subscription_charges_updated_by');
            $table->unique(['subscription_id', 'period_start'], 'uq_subscription_charges_period');
            $table->index(['user_id', 'status', 'period_start'], 'ix_subscription_charges_user_status_period');

            $table->foreign('user_id', 'fk_subscription_charges_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['subscription_id', 'user_id'], 'fk_subscription_charges_subscription')->references(['id', 'user_id'])->on('subscriptions')->cascadeOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `subscription_charges` ADD CONSTRAINT `ck_subscription_charges_period_order` CHECK (`period_end` >= `period_start`)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_charges');
    }
};
