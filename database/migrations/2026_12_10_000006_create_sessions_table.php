<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 6 of 64 — sessions — Laravel database session driver. user_id is a plain indexed column (no
 * foreign key).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->string('id', 255)->primary();
            $table->char('user_id', 26)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity');

            $table->index('user_id', 'ix_sessions_user_id');
            $table->index('last_activity', 'ix_sessions_last_activity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
