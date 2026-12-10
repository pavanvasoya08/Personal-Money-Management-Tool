<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 47 of 64 — snapshot_revisions — class D; append-only record of recalculations and D-20 line
 * removals. Kept 8 years.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapshot_revisions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('snapshot_id', 26);
            $table->smallInteger('from_version');
            $table->smallInteger('to_version');
            $table->json('previous_figures');
            $table->string('reason', 255)->nullable();
            $table->char('recalculated_by', 26);
            $table->dateTime('created_at');

            $table->index('snapshot_id', 'ix_snapshot_revisions_snapshot');
            $table->index(['user_id', 'created_at'], 'ix_snapshot_revisions_user_created');
            $table->index('created_at', 'ix_snapshot_revisions_created');
            $table->index('recalculated_by', 'ix_snapshot_revisions_recalculated_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snapshot_revisions');
    }
};
