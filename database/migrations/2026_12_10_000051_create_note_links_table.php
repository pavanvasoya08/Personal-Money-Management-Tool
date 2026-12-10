<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 51 of 64 — note_links — class B; polymorphic links; target ownership checked by the service.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('note_links', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('note_id', 26);
            $table->string('linkable_type', 30);
            $table->char('linkable_id', 26);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_note_links_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_note_links_user_deleted');
            $table->index('deletion_batch_id', 'ix_note_links_deletion_batch');
            $table->index('deleted_by', 'ix_note_links_deleted_by');
            $table->index('created_by', 'ix_note_links_created_by');
            $table->index('updated_by', 'ix_note_links_updated_by');
            $table->unique(['note_id', 'linkable_type', 'linkable_id'], 'uq_note_links_target');
            $table->index(['linkable_type', 'linkable_id'], 'ix_note_links_linkable');

            $table->foreign('user_id', 'fk_note_links_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['note_id', 'user_id'], 'fk_note_links_note')->references(['id', 'user_id'])->on('notes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('note_links');
    }
};
