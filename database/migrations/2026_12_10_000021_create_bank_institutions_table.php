<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 21 of 64 — bank_institutions — (BNK) a bank the user deals with.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_institutions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->string('branch', 150)->nullable();
            $table->string('ifsc_code', 11)->nullable();
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_bank_institutions_id_user');
            $table->unique(['user_id', 'reference'], 'uq_bank_institutions_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_bank_institutions_user_deleted');
            $table->index('deletion_batch_id', 'ix_bank_institutions_deletion_batch');
            $table->index('deleted_by', 'ix_bank_institutions_deleted_by');
            $table->index('created_by', 'ix_bank_institutions_created_by');
            $table->index('updated_by', 'ix_bank_institutions_updated_by');

            $table->foreign('user_id', 'fk_bank_institutions_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_institutions');
    }
};
