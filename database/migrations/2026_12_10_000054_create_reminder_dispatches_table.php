<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 54 of 64 — reminder_dispatches — class D; one delivery of one reminder stage on one channel; no
 * amount, title or body. Deleted 1 year after sent_at (U-4).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_dispatches', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('reminder_id', 26);
            $table->string('stage', 30);
            $table->string('channel', 30);
            $table->date('sent_on');
            $table->dateTime('sent_at');
            $table->string('result', 30);
            $table->dateTime('created_at');

            $table->unique(['reminder_id', 'stage', 'channel', 'sent_on'], 'uq_reminder_dispatches_once_per_day');
            $table->index('sent_at', 'ix_reminder_dispatches_sent_at');
            $table->index('user_id', 'ix_reminder_dispatches_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_dispatches');
    }
};
