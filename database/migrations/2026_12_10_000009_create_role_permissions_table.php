<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 9 of 64 — role_permissions
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('role_id', 26);
            $table->char('permission_id', 26);
            $table->dateTime('created_at');
            $table->dateTime('updated_at');
            $table->primary(['role_id', 'permission_id']);

            $table->index('permission_id', 'ix_role_permissions_permission');

            $table->foreign('role_id', 'fk_role_permissions_role')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_id', 'fk_role_permissions_permission')->references('id')->on('permissions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_permissions');
    }
};
