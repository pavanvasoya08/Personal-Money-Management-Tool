<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 37 of 64 — taggables — class B; tag links for transactions and notes. The target is polymorphic;
 * its ownership is checked by the service (Conventions).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taggables', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('user_id', 26);
            $table->char('tag_id', 26);
            $table->string('taggable_type', 60);
            $table->char('taggable_id', 26);
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();
            $table->primary(['tag_id', 'taggable_type', 'taggable_id']);

            $table->index(['user_id', 'deleted_at'], 'ix_taggables_user_deleted');
            $table->index('deletion_batch_id', 'ix_taggables_deletion_batch');
            $table->index('deleted_by', 'ix_taggables_deleted_by');
            $table->index('created_by', 'ix_taggables_created_by');
            $table->index('updated_by', 'ix_taggables_updated_by');
            $table->index(['taggable_type', 'taggable_id'], 'ix_taggables_target');

            $table->foreign('user_id', 'fk_taggables_user')->references('id')->on('users')->restrictOnDelete();
            $table->foreign(['tag_id', 'user_id'], 'fk_taggables_tag')->references(['id', 'user_id'])->on('tags')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taggables');
    }
};
