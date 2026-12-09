<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 19 of 64 — audit_logs (AUD, global) — the protected system record; kept 8 years (D-02). metadata
 * holds non-financial context only.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_audit_logs`
            SQL);
        DB::statement(<<<'SQL'
            CREATE SEQUENCE `seq_audit_logs` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE
            SQL);
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->unsignedBigInteger('seq');
            $table->string('reference', 20);
            $table->char('actor_id', 26)->nullable();
            $table->string('actor_type', 30);
            $table->string('event', 60);
            $table->string('module', 60)->nullable();
            $table->char('subject_user_id', 26)->nullable();
            $table->string('record_type', 60)->nullable();
            $table->string('record_reference', 20)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->dateTime('created_at');

            $table->unique('seq', 'uq_audit_logs_seq');
            $table->unique('reference', 'uq_audit_logs_reference');
            $table->index('created_at', 'ix_audit_logs_created');
            $table->index(['subject_user_id', 'created_at'], 'ix_audit_logs_subject_created');
            $table->index('actor_id', 'ix_audit_logs_actor');
        });
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_audit_logs_reference` BEFORE INSERT ON `audit_logs` FOR EACH ROW
            BEGIN
              SET NEW.`seq` = NEXT VALUE FOR `seq_audit_logs`;
              SET NEW.`reference` = CONCAT('AUD-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
            END
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_audit_logs`
            SQL);
    }
};
