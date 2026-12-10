<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 22 of 64 — contacts — (CON) payees and payers.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('name', 150);
            $table->string('contact_type', 30)->default('person');
            $table->string('phone', 20)->nullable();
            $table->string('email', 191)->nullable();
            $table->text('notes')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_contacts_id_user');
            $table->unique(['user_id', 'reference'], 'uq_contacts_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_contacts_user_deleted');
            $table->index('deletion_batch_id', 'ix_contacts_deletion_batch');
            $table->index('deleted_by', 'ix_contacts_deleted_by');
            $table->index('created_by', 'ix_contacts_created_by');
            $table->index('updated_by', 'ix_contacts_updated_by');

            $table->foreign('user_id', 'fk_contacts_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
