<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 15 of 64 — reference_sequences — per-user display numbers (R-1, U-9). scope_key is a user ULID (or
 * 'global'); last_number only ever increases. Allocation: procedure pmm_next_reference (file 120).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_sequences', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->string('scope_key', 26);
            $table->string('prefix', 5);
            $table->unsignedBigInteger('last_number')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['scope_key', 'prefix'], 'uq_reference_sequences_scope_prefix');
        });
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_reference_sequences_never_decrease` BEFORE UPDATE ON `reference_sequences` FOR EACH ROW
            BEGIN
              IF NEW.`last_number` < OLD.`last_number` OR NEW.`scope_key` <> OLD.`scope_key` OR NEW.`prefix` <> OLD.`prefix` THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'reference_sequences.last_number can only increase (U-9)';
              END IF;
            END
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_sequences');
    }
};
