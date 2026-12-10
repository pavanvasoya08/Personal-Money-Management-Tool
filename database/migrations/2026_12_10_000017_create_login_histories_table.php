<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 17 of 64 — login_histories — kept 2 years (D-02, I-5).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_histories', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26)->nullable();
            $table->string('email_attempted', 191)->nullable();
            $table->string('event', 30);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('device_id', 26)->nullable();
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at'], 'ix_login_histories_user_created');
            $table->index(['ip_address', 'created_at'], 'ix_login_histories_ip_created');
            $table->index('created_at', 'ix_login_histories_created');
            $table->index('device_id', 'ix_login_histories_device');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_histories');
    }
};
