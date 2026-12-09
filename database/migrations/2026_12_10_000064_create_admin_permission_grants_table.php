<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 64 of 64 — admin_permission_grants — N-1, N-8: administrative permissions the Super Admin grants
 * to each Admin. Only admin users; only admin-scope keys marked grantable (trigger below). Every change is
 * audited by the grant service.
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_permission_grants', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('user_id', 26);
            $table->char('permission_id', 26);
            $table->char('granted_by', 26);
            $table->dateTime('granted_at');
            $table->primary(['user_id', 'permission_id']);

            $table->index('permission_id', 'ix_admin_permission_grants_permission');
            $table->index('granted_by', 'ix_admin_permission_grants_granted_by');

            $table->foreign('user_id', 'fk_admin_permission_grants_user')->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('permission_id', 'fk_admin_permission_grants_permission')->references('id')->on('permissions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_permission_grants');
    }
};
