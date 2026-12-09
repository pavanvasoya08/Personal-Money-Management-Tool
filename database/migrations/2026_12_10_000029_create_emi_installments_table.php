<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 29 of 64 — emi_installments — class B; the schedule of an EMI plan, deleted and restored with it.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emi_installments', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('emi_id', 26);
            $table->smallInteger('installment_no');
            $table->date('due_date');
            $table->decimal('principal_component', 15, 2);
            $table->decimal('interest_component', 15, 2);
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

            $table->unique(['id', 'user_id'], 'uq_emi_installments_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_emi_installments_user_deleted');
            $table->index('deletion_batch_id', 'ix_emi_installments_deletion_batch');
            $table->index('deleted_by', 'ix_emi_installments_deleted_by');
            $table->index('created_by', 'ix_emi_installments_created_by');
            $table->index('updated_by', 'ix_emi_installments_updated_by');
            $table->unique(['emi_id', 'installment_no'], 'uq_emi_installments_emi_no');
            $table->index(['user_id', 'status', 'due_date'], 'ix_emi_installments_user_status_due');

            $table->foreign('user_id', 'fk_emi_installments_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['emi_id', 'user_id'], 'fk_emi_installments_emi')->references(['id', 'user_id'])->on('emis')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emi_installments');
    }
};
