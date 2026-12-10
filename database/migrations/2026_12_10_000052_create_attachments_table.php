<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 52 of 64 — attachments — (ATT) files on a private disk, served only through an ownership-checked
 * route; standalone financial documents have no attachable target.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('attachable_type', 30)->nullable();
            $table->char('attachable_id', 26)->nullable();
            $table->boolean('is_financial_document')->default(0);
            $table->string('document_type', 30)->nullable();
            $table->string('title', 200);
            $table->string('original_filename', 255);
            $table->string('storage_path', 255);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->date('document_date')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_attachments_id_user');
            $table->unique(['user_id', 'reference'], 'uq_attachments_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_attachments_user_deleted');
            $table->index('deletion_batch_id', 'ix_attachments_deletion_batch');
            $table->index('deleted_by', 'ix_attachments_deleted_by');
            $table->index('created_by', 'ix_attachments_created_by');
            $table->index('updated_by', 'ix_attachments_updated_by');
            $table->index(['attachable_type', 'attachable_id'], 'ix_attachments_attachable');
            $table->index(['user_id', 'is_financial_document'], 'ix_attachments_user_library');

            $table->foreign('user_id', 'fk_attachments_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `attachments` ADD CONSTRAINT `ck_attachments_target_pair` CHECK (`attachable_type` is null = (`attachable_id` is null))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
