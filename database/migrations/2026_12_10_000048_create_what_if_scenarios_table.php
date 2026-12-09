<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 48 of 64 — what_if_scenarios — saved simulator inputs and results; no foreign key to any financial
 * table (MRD Part 19).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('what_if_scenarios', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('name', 150);
            $table->json('baseline');
            $table->json('assumptions');
            $table->json('results')->nullable();
            $table->dateTime('last_run_at')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->dateTime('deleted_at')->nullable();
            $table->char('deleted_by', 26)->nullable();
            $table->char('deletion_batch_id', 26)->nullable();

            $table->unique(['id', 'user_id'], 'uq_what_if_scenarios_id_user');
            $table->index(['user_id', 'deleted_at'], 'ix_what_if_scenarios_user_deleted');
            $table->index('deletion_batch_id', 'ix_what_if_scenarios_deletion_batch');
            $table->index('deleted_by', 'ix_what_if_scenarios_deleted_by');
            $table->index('created_by', 'ix_what_if_scenarios_created_by');
            $table->index('updated_by', 'ix_what_if_scenarios_updated_by');

            $table->foreign('user_id', 'fk_what_if_scenarios_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('what_if_scenarios');
    }
};
