<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 27 of 64 — loans — money lent (LND) or borrowed (BRW); each prefix its own per-user sequence.
 * Write-off: transactions.write_off_loan_id (D-09).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('direction', 30);
            $table->char('contact_id', 26);
            $table->decimal('principal', 15, 2);
            $table->string('interest_type', 30)->default('none');
            $table->decimal('interest_rate_annual', 6, 3)->nullable();
            $table->decimal('interest_fixed_amount', 15, 2)->nullable();
            $table->dateTime('occurred_at')->default(DB::raw('UTC_TIMESTAMP()'));
            $table->date('due_date')->nullable();
            $table->decimal('outstanding_amount', 15, 2);
            $table->string('status', 30)->default('open');
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_loans_id_user');
            $table->unique(['user_id', 'reference'], 'uq_loans_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_loans_user_deleted');
            $table->index('deletion_batch_id', 'ix_loans_deletion_batch');
            $table->index('deleted_by', 'ix_loans_deleted_by');
            $table->index('created_by', 'ix_loans_created_by');
            $table->index('updated_by', 'ix_loans_updated_by');

            $table->foreign('user_id', 'fk_loans_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['contact_id', 'user_id'], 'fk_loans_contact')->references(['id', 'user_id'])->on('contacts')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `loans` ADD CONSTRAINT `ck_loans_principal_positive` CHECK (`principal` > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
