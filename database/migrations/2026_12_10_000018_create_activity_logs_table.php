<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 18 of 64 — activity_logs (ACT, global) — kept 5 years (D-02).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_activity_logs`
            SQL);
        DB::statement(<<<'SQL'
            CREATE SEQUENCE `seq_activity_logs` START WITH 1 INCREMENT BY 1 MINVALUE 1 NOCACHE
            SQL);
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->unsignedBigInteger('seq');
            $table->string('reference', 20);
            $table->char('user_id', 26);
            $table->char('actor_id', 26)->nullable();
            $table->string('event_type', 60);
            $table->string('module', 60);
            $table->string('record_type', 60)->nullable();
            $table->char('record_id', 26)->nullable();
            $table->string('record_reference', 20)->nullable();
            $table->string('description', 255);
            $table->json('changes')->nullable();
            $table->string('safe_reference', 60)->nullable();
            $table->boolean('is_admin_visible')->default(0);
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('result', 30);
            $table->dateTime('created_at');

            $table->unique('seq', 'uq_activity_logs_seq');
            $table->unique('reference', 'uq_activity_logs_reference');
            $table->index(['user_id', 'created_at'], 'ix_activity_logs_user_created');
            $table->index(['user_id', 'event_type', 'created_at'], 'ix_activity_logs_user_event_created');
            $table->index(['is_admin_visible', 'created_at'], 'ix_activity_logs_admin_visible_created');
            $table->index('created_at', 'ix_activity_logs_created');
            $table->index('actor_id', 'ix_activity_logs_actor');
            $table->index(['record_type', 'record_id'], 'ix_activity_logs_record');
        });
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER `trg_activity_logs_reference` BEFORE INSERT ON `activity_logs` FOR EACH ROW
            BEGIN
              SET NEW.`seq` = NEXT VALUE FOR `seq_activity_logs`;
              SET NEW.`reference` = CONCAT('ACT-', IF(NEW.`seq` < 1000000, LPAD(NEW.`seq`, 6, '0'), NEW.`seq`));
            END
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        DB::statement(<<<'SQL'
            DROP SEQUENCE IF EXISTS `seq_activity_logs`
            SQL);
    }
};
