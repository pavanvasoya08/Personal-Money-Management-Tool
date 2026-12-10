<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 16 of 64 — application_settings — key-value configuration managed by the Super Admin; changes
 * audited.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_settings', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->string('key', 100)->primary();
            $table->json('value');
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('updated_at');

            $table->index('updated_by', 'ix_application_settings_updated_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_settings');
    }
};
