<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 1 of 64 — cache
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->string('key', 255)->primary();
            $table->mediumText('value');
            $table->integer('expiration');

            $table->index('expiration', 'ix_cache_expiration');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cache');
    }
};
