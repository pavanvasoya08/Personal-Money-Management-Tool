<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 50 of 64 — notes — (NTE) private notes (MRD Part 20); body_html cleaned on save.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('reference', 20);
            $table->string('title', 200);
            $table->mediumText('body_html');
            $table->mediumText('body_text');
            $table->char('note_category_id', 26)->nullable();
            $table->boolean('is_pinned')->default(0);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_notes_id_user');
            $table->unique(['user_id', 'reference'], 'uq_notes_user_reference');
            $table->index(['user_id', 'deleted_at'], 'ix_notes_user_deleted');
            $table->index('deletion_batch_id', 'ix_notes_deletion_batch');
            $table->index('deleted_by', 'ix_notes_deleted_by');
            $table->index('created_by', 'ix_notes_created_by');
            $table->index('updated_by', 'ix_notes_updated_by');
            $table->fullText(['title', 'body_text'], 'ft_notes_title_body');

            $table->foreign('user_id', 'fk_notes_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['note_category_id', 'user_id'], 'fk_notes_note_category')->references(['id', 'user_id'])->on('note_categories')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes');
    }
};
