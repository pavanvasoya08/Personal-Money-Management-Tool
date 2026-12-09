<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 63 of 64 — notification_dispatches — class D; one row per non-reminder notification delivery on
 * one channel. Never stores amounts, titles, bodies, addresses, codes, tokens or secrets. Deleted 1 year
 * after created_at (U-4).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_dispatches', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('notification_type', 60);
            $table->string('channel', 10);
            $table->string('recipient_role', 20)->nullable();
            $table->char('notification_id', 36)->nullable();
            $table->string('subject_type', 60)->nullable();
            $table->string('subject_reference', 20)->nullable();
            $table->string('status', 20);
            $table->string('failure_code', 60)->nullable();
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at'], 'ix_notification_dispatches_user_created');
            $table->index('created_at', 'ix_notification_dispatches_created');
            $table->index(['notification_type', 'subject_reference', 'channel'], 'ix_notification_dispatches_sent_check');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_dispatches');
    }
};
