<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table 61 of 64 — mobile_change_requests — D-01 self-service only; the confirmation link goes to the
 * registered email. Hash only. Deleted 30 days after retention_from (N-7).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_change_requests', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('new_mobile', 20);
            $table->char('token_hash', 64);
            $table->char('requested_by', 26);
            $table->dateTime('expires_at');
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('retention_from')->storedAs('coalesce(`verified_at`,`cancelled_at`,`expires_at`)');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_mobile_change_requests_id_user');
            $table->index('created_by', 'ix_mobile_change_requests_created_by');
            $table->index('updated_by', 'ix_mobile_change_requests_updated_by');
            $table->index('retention_from', 'ix_mobile_change_requests_retention');
            $table->index('requested_by', 'ix_mobile_change_requests_requested_by');

            $table->foreign('user_id', 'fk_mobile_change_requests_user')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_change_requests');
    }
};
