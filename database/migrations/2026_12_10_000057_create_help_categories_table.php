<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 57 of 64 — help_categories — class E; hidden (is_visible = 0), never deleted.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_categories', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->string('name', 100);
            $table->string('slug', 100);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_visible')->default(1);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('slug', 'uq_help_categories_slug');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_categories');
    }
};
