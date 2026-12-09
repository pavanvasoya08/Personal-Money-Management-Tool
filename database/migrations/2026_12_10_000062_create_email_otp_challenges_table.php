<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Table 62 of 64 — email_otp_challenges — R-4, U-3, N-5, N-9: email one-time codes. Only an HMAC-SHA256 of
 * the code is stored. Five wrong attempts invalidate the code; the account is not locked. Deleted 30 days
 * after retention_from (N-7).
 *
 * Generated from the approved Phase 3 schema (database/sql/schema); parity is checked by
 * database/sql/tests/parity.php. Edit both together.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_otp_challenges', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->char('id', 26)->primary();
            $table->char('user_id', 26);
            $table->string('purpose', 30);
            $table->char('code_hash', 64);
            $table->dateTime('expires_at');
            $table->smallInteger('attempts')->default(0);
            $table->dateTime('consumed_at')->nullable();
            $table->dateTime('invalidated_at')->nullable();
            $table->string('invalidated_reason', 30)->nullable();
            $table->dateTime('retention_from')->storedAs('coalesce(`consumed_at`,`invalidated_at`,`expires_at`)');
            $table->char('created_by', 26)->nullable();
            $table->char('updated_by', 26)->nullable();
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->unique(['id', 'user_id'], 'uq_email_otp_challenges_id_user');
            $table->index('created_by', 'ix_email_otp_challenges_created_by');
            $table->index('updated_by', 'ix_email_otp_challenges_updated_by');
            $table->index(['user_id', 'purpose', 'created_at'], 'ix_email_otp_challenges_resend');
            $table->index('retention_from', 'ix_email_otp_challenges_retention');

            $table->foreign('user_id', 'fk_email_otp_challenges_user')->references('id')->on('users')->restrictOnDelete();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE `email_otp_challenges` ADD CONSTRAINT `ck_email_otp_challenges_attempts` CHECK (`attempts` >= 0)
            SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE `email_otp_challenges` ADD CONSTRAINT `ck_email_otp_challenges_invalidation_pair` CHECK (`invalidated_at` is null = (`invalidated_reason` is null))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('email_otp_challenges');
    }
};
