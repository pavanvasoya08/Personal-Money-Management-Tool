<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 56 of 64 — exports — class C; background exports (R-8); available exactly 24 hours from ready_at
 * (U-5).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exports', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('module', 60);
            $table->string('report_type', 60);
            $table->json('parameters');
            $table->string('format', 10);
            $table->string('status', 30);
            $table->dateTime('ready_at')->nullable();
            $table->string('storage_path', 255)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('downloaded_at')->nullable();
            $table->dateTime('ready_notified_at')->nullable();
            $table->dateTime('file_deleted_at')->nullable();
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_exports_id_user');
            $table->index('created_by', 'ix_exports_created_by');
            $table->index('updated_by', 'ix_exports_updated_by');
            $table->index(['user_id', 'status', 'expires_at'], 'ix_exports_user_status_expires');
            $table->index(['status', 'expires_at'], 'ix_exports_status_expires');

            $table->foreign('user_id', 'fk_exports_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `exports` ADD CONSTRAINT `ck_exports_expiry_24h` CHECK (`expires_at` is null or `ready_at` is not null and `expires_at` = `ready_at` + interval 24 hour)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('exports');
    }
};
