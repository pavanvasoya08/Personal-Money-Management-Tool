<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 20 of 64 — payment_methods — system list managed under Application Settings; not user financial
 * data. A method in use is deactivated, never deleted.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->string('code', 30);
            $table->string('name', 60);
            $table->boolean('is_active')->default(1);
            $table->smallInteger('sort_order')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('code', 'uq_payment_methods_code');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
