<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 55 of 64 — notifications — class C; Laravel database notifications (Dashboard Notifications). data
 * holds a template key and the subject reference only. Read rows deleted 90 days after read_at (U-4).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->string('type', 255);
            $table->string('notifiable_type', 255);
            $table->char('notifiable_id', 26);
            $table->json('data');
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->index(['notifiable_type', 'notifiable_id'], 'ix_notifications_notifiable');
            $table->index(['notifiable_id', 'read_at'], 'ix_notifications_notifiable_read');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
