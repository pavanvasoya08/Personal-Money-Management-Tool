<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 8 of 64 — permissions — seeded from the Roles & Permissions Matrix; never edited in the interface.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->string('key', 100);
            $table->string('module', 60);
            $table->string('action', 30);
            $table->string('scope', 10);
            $table->string('description', 255);
            $table->boolean('admin_grantable')->default(0);
            $table->boolean('admin_default')->default(0);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique('key', 'uq_permissions_key');
            $table->index(['scope', 'module'], 'ix_permissions_scope_module');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `permissions` ADD CONSTRAINT `ck_permissions_scope` CHECK (`scope` in ('own','admin'))
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `permissions` ADD CONSTRAINT `ck_permissions_grantable_admin_only` CHECK (`admin_grantable` = 0 or `scope` = 'admin')
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `permissions` ADD CONSTRAINT `ck_permissions_default_needs_grantable` CHECK (`admin_default` = 0 or `scope` = 'admin' and `admin_grantable` = 1)
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
