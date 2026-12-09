<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 36 of 64 — transaction_corrections — class D correction history (MRD Part 9); append-only; ids are
 * plain indexed columns. Redacted only through pmm_redact_* procedures (file 120). Kept 8 years.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_corrections', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->char('transaction_id', 26)->nullable();
            $table->string('transaction_reference', 20);
            $table->string('action', 30);
            $table->json('changed_fields')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->char('actor_id', 26);
            $table->dateTime('created_at');

            $table->index(['user_id', 'created_at'], 'ix_transaction_corrections_user_created');
            $table->index('transaction_id', 'ix_transaction_corrections_transaction');
            $table->index('created_at', 'ix_transaction_corrections_created');
            $table->index('actor_id', 'ix_transaction_corrections_actor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transaction_corrections');
    }
};
