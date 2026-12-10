<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 14 of 64 — user_devices — a new device triggers a security email.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_devices', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('device_hash', 64);
            $table->string('browser', 100)->nullable();
            $table->string('platform', 100)->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at');
            $table->string('last_ip', 45)->nullable();
            $table->dateTime('revoked_at')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_user_devices_id_user');
            $table->unique(['user_id', 'device_hash'], 'uq_user_devices_user_device');
            $table->index('created_by', 'ix_user_devices_created_by');
            $table->index('updated_by', 'ix_user_devices_updated_by');

            $table->foreign('user_id', 'fk_user_devices_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
    }
};
